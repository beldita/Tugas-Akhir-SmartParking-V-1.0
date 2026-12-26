# Use case dan alur sistem

[Indeks dokumentasi](../README.md)

## Use case

~~~mermaid
flowchart LR
    Driver["Pengemudi anonim"]
    Operator["Operator terautentikasi"]
    Device["Perangkat IoT atau simulator"]
    subgraph App["Sistem Smart Parking"]
        Open(["Mulai atau akhiri sesi parkir"])
        Route(["Lihat rute dan konfirmasi posisi"])
        Observe(["Pantau okupansi, sensor dan sesi"])
        Edit(["Kelola topologi dan pengaturan"])
        Copilot(["Baca ringkasan operasional"])
        Publish(["Kirim observasi sensor"])
    end
    Driver --- Open
    Driver --- Route
    Operator --- Observe
    Operator --- Edit
    Operator --- Copilot
    Device --- Publish
    Operator --- Command(["Atur indikator slot"])
~~~

| Aktor | Hasil | Kondisi khusus |
| --- | --- | --- |
| Pengemudi | Memilih gerbang, mendapat rute, mengonfirmasi simpang, mengakhiri sesi | Gerbang yang sudah menunggu pengukuran dapat memberi HTTP 409. API sesi membutuhkan token anonim. |
| Operator | Melihat kondisi parkir, mengelola data topologi dan pengaturan | Masuk melalui panel operator. Ringkasan copilot bersifat baca saja. |
| Perangkat atau simulator | Mengirim panjang kendaraan, okupansi slot atau status jalur | Sensor harus terdaftar dan payload mengikuti jenis sensornya. |

Sumber rute aplikasi ada pada [web](../../backend/laravel/routes/web.php) dan [API](../../backend/laravel/routes/api.php).

## Arsitektur layanan

~~~mermaid
flowchart TD
    Nodes["ESP32 atau simulator"] -->|MQTT| EMQX
    EMQX --> Subscriber["Subscriber Python"]
    Subscriber -->|HTTP telemetry| Laravel
    Browser["Browser"] <-->|HTTP dan polling sesi| Laravel
    Laravel <-->|SQL| PostgreSQL
    Laravel --> Queue["Antrean parking"]
    Queue --> Worker["Laravel worker"]
    Worker -->|Snapshot graf dan kendaraan| FastAPI
    Worker -->|Revisi rute| PostgreSQL
~~~

Laravel membentuk snapshot dari data topologi dan sensor yang aktif. Planner
menyaring slot yang cocok dan terjangkau, memakai A* untuk biaya akses dalam
pemilihan slot, lalu Dijkstra untuk rute ke tujuan. Lihat [kode planner](../../algorithm/parking_planner).

## Alur navigasi

~~~mermaid
sequenceDiagram
    actor Driver as Pengemudi
    participant Web as Laravel
    participant Worker as Worker parking
    participant DB as PostgreSQL
    participant Planner as FastAPI
    Driver->>Web: Buka sesi<br/>dengan gate_code
    Web-->>Driver: ID sesi dan token
    Note over Web,Worker: MEASURED diterima melalui subscriber
    Web->>Worker: Jadwalkan perencanaan
    Worker->>Planner: Snapshot dan dimensi kendaraan
    Planner-->>Worker: Hasil slot dan rute atau NO_ROUTE
    Worker->>DB: Simpan status dan revisi
    Driver->>Web: Poll sesi dengan token
    Web->>DB: Baca sesi dan revisi terakhir
    Web-->>Driver: Status atau revisi terbaru
    Driver->>Web: Konfirmasi posisi<br/>atau akhiri sesi
~~~

## Perhitungan ulang rute

~~~mermaid
flowchart TD
    A["Observasi slot atau jalur diterapkan"] --> B{"Memengaruhi sesi yang sedang berjalan?"}
    B -->|Tidak| C["Pertahankan revisi sesi"]
    B -->|Ya| D["Jadwalkan worker parking"]
    D --> E["Hitung ulang dari simpang terakhir"]
    E --> F{"Rute tersedia?"}
    F -->|Ya| G["Simpan revisi dan slot terpilih"]
    F -->|Tidak| H["Simpan status NO_ROUTE"]
    G --> I["Browser mengambil revisi baru lewat polling"]
    H --> I
~~~

## Status perencanaan sesi

~~~mermaid
stateDiagram-v2
    [*] --> WAITING_FOR_MEASUREMENT
    WAITING_FOR_MEASUREMENT --> PENDING : panjang diterima
    PENDING --> SUCCESS : rute ditemukan
    PENDING --> NO_ROUTE : akses tidak tersedia
    PENDING --> PLANNER_UNAVAILABLE : layanan gagal
    SUCCESS --> SUCCESS : revisi tersedia
    SUCCESS --> NO_ROUTE : alternatif habis
    NO_ROUTE --> SUCCESS : akses pulih dan rute ditemukan
~~~

Diagram menunjukkan hasil utama perencanaan. Sesi dapat diakhiri pengguna (ENDED) atau kedaluwarsa (EXPIRED). Saat perhitungan ulang, worker mencoba slot yang sudah dipilih sebelum mencari alternatif. [Layanan navigasi](../../backend/laravel/app/Services/DriverNavigation.php)

Lihat [kontrak integrasi](integrasi.md) dan [ERD](basis-data.md).
