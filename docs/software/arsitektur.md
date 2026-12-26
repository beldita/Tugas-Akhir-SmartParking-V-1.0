# Arsitektur software dan alur aplikasi

Laravel dan PostgreSQL menyimpan keadaan operasional. FastAPI menghitung slot dan lintasan dari snapshot yang dikirim Laravel. Node ESP32 mengirim observasi masing-masing melalui EMQX. Browser memuat halaman dan API dari Laravel serta menerima pemberitahuan real-time lewat Reverb.

## Komponen

~~~mermaid
flowchart LR
    A["ESP32 A dan A-J · Lantai 1 dan palang"] -->|"MQTT"| E["EMQX"]
    B["ESP32 B dan B-J · Lantai 2"] -->|"MQTT"| E
    E -->|"Subscribe"| M["Consumer PHP dalam Laravel"]
    M -->|"HTTP POST telemetry"| N["Nginx"]
    D["Browser pengemudi dan operator"] -->|"HTTP / HTTPS"| N
    N -->|"FastCGI"| L["Laravel"]
    L -->|"SQL"| P[("PostgreSQL")]
    L -->|"Snapshot JSON"| F["FastAPI · A* dan Dijkstra"]
    L -->|"Broadcast"| R["Laravel Reverb"]
    R -->|"WebSocket"| D
    L -.->|"Queue / cache sesuai konfigurasi"| Q["Worker Artisan dan Redis"]
~~~

| Komponen | File dan tugas |
| --- | --- |
| Edge | [Arsitektur hardware](../hardware/arsitektur-dan-flowchart.md) memuat kontrol lokal dan pembagian perangkat. |
| MQTT | [Consumer Laravel](../../backend/laravel/app/Console/Commands/ConsumeMqttTelemetry.php) melakukan subscribe dan meneruskan JSON melalui HTTP. |
| API ingest | [SensorTelemetryController](../../backend/laravel/app/Http/Controllers/SensorTelemetryController.php) membuat event dan periode sensor. Observasi BLOCKED yang lebih baru dapat memicu reroute secara sinkron. |
| Sesi/rute | [ParkingRoutePlanner](../../backend/laravel/app/Services/ParkingRoutePlanner.php) membangun snapshot, memanggil FastAPI, menyimpan rute dan mengubah status reservasi. |
| Algoritma | [FastAPI](../../algorithm/app/main.py) dan [routing.py](../../algorithm/app/routing.py). Snapshot berisi node, edge, slot, serta ID edge terblokir. |
| Web | [Rute web Laravel](../../backend/laravel/routes/web.php), halaman driver dan operator berbasis Blade. Operator perlu login. Pengemudi menggunakan token publik sesi. |
| Realtime | [RouteUpdated](../../backend/laravel/app/Events/RouteUpdated.php) mengirim ke channel publik `parking.session.{token}`. [ParkingStateUpdated](../../backend/laravel/app/Events/ParkingStateUpdated.php) mengirim ke channel privat `parking.operator`. [Klien Echo](../../backend/laravel/resources/js/app.js) memuat ulang halaman ketika menerima event. |

Compose menjalankan worker umum dan Redis. Jalur reroute yang dijelaskan di sini dipanggil langsung oleh controller ingest dan tidak bergantung pada antrean khusus untuk memulai kalkulasi.

## Alur pengemudi

~~~mermaid
sequenceDiagram
    actor Driver as Pengemudi
    participant L as Laravel
    participant P as PostgreSQL
    participant F as FastAPI

    Driver->>L: Buka halaman awal dan kirim jenis serta dimensi kendaraan
    L->>P: Baca revisi topologi aktif dan status operasional
    L->>F: POST /route-plans dengan snapshot dan kendaraan
    F->>F: Saring slot AVAILABLE yang kompatibel
    F->>F: Urutkan kandidat dengan A*
    F->>F: Hitung lintasan kandidat terpilih dengan Dijkstra
    F-->>L: SUCCESS atau NO_ROUTE
    L->>P: Simpan sesi dan revisi awal
    opt SUCCESS
        L->>P: Tandai slot terpilih RESERVED
    end
    L-->>Driver: Halaman sesi atau JSON sesuai jenis permintaan
~~~

Origin default adalah `L1-ENTRY`. FastAPI memilih kandidat yang dapat dijangkau dengan kombinasi status, tipe dan dimensi kendaraan. Skor A* memakai bobot edge dan heuristik jarak Euclidean dari koordinat node. Pada skor sama tie-break menggunakan ID slot. Dijkstra menghitung biaya rute kandidat terpilih pada graf berarah, tanpa edge tidak aktif atau terblokir. Validasi konsistensi skala koordinat dan bobot diperlukan ketika denah fisik dibuat.

## Alur reroute

~~~mermaid
flowchart TD
    B["Observasi BLOCKED yang lebih baru"]
    A{"Sesi ACTIVE dengan edge terdampak?"}
    P["Hitung lintasan menuju slot yang sama"]
    S{"Lintasan tersedia?"}
    K["Simpan revisi lintasan"]
    F["Minta slot alternatif dari planner"]
    X{"Alternatif tersedia?"}
    R["Perbarui reservasi dan revisi"]
    N["Set sesi NO_ROUTE"]
    V["Broadcast RouteUpdated"]
    B --> A
    A -->|"Ya"| P --> S
    A -->|"Tidak"| E["Selesai"]
    S -->|"Ya"| K --> V
    S -->|"Tidak"| F --> X
    X -->|"Ya"| R --> V
    X -->|"Tidak"| N --> V
~~~

Reroute memakai origin yang tersimpan pada sesi. Implementasi belum menerima pembaruan posisi pengemudi. Pada kode saat ini, sesi baru menyimpan `plan.status` dari FastAPI, sehingga hasil sukses adalah `SUCCESS`, sementara query reroute memilih `ACTIVE`. Uji reroute unit/fitur menyiapkan status `ACTIVE` secara eksplisit. Penyelarasan status adalah prasyarat sebelum mengandalkan reroute otomatis untuk semua sesi yang baru dibuat. Untuk detail event sensor, lihat [MQTT dan API](mqtt-dan-api.md).
