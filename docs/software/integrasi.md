# Integrasi MQTT dan API

[Indeks dokumentasi](../README.md)

## Jalur telemetri

~~~mermaid
flowchart LR
    N["Node atau simulator"] -->|Topik dan JSON| E["EMQX"]
    E --> S["Subscriber Python"]
    S -->|POST /api/telemetry/sensors| L["Laravel"]
    L --> V{"Sensor dan payload valid?"}
    V -->|Tidak| X["Tolak dengan respons validasi"]
    V -->|Ya| DB["Event dan periode sensor"]
    DB --> R["Efek pada sesi, slot atau edge"]
~~~

Topik memakai `smart-parking/{site}/sensors/{sensorCode}/telemetry`. Port MQTT
internal `emqx:1883`, port host Compose bawaan `1884`. Cocokkan site dengan
konfigurasi deployment dan sensor_code dengan data yang didaftarkan. Subscriber
meneruskan kode sensor dari topik. Untuk observasi baru, kirim `event_id` berupa UUID unik, `observed_at` berupa
waktu ISO 8601 dengan zona waktu, dan `source`, misalnya `simulator`. Saat retry, pertahankan UUID dan payload observasi.
[Subscriber](../../algorithm/worker/subscriber.py) · [Layanan ingest](../../backend/laravel/app/Services/SensorTelemetry.php)

| Jenis sensor | Status | Data tambahan |
| --- | --- | --- |
| GATE_LENGTH | MEASURED | `length_m` positif |
| SLOT_OCCUPANCY | AVAILABLE, OCCUPIED | Sensor ditautkan ke slot |
| INTERSECTION_OBSTACLE | CLEAR, BLOCKED, PASSING | BLOCKED memerlukan edge yang valid dari payload atau pemetaan sensor |

Ingest mendeduplikasi `event_id`, menyimpan histori dan menerapkan observasi yang
lebih baru. Timeout hardware tidak dianggap CLEAR atau AVAILABLE.

## Call flow MQTT

~~~mermaid
sequenceDiagram
    participant D as ESP32 atau simulator
    participant B as EMQX
    participant S as Subscriber Python
    participant L as Laravel
    participant DB as PostgreSQL
    participant W as Worker parking
    participant F as FastAPI
    actor U as Pengemudi

    S->>B: SUBSCRIBE topik telemetri, QoS 1
    D->>B: PUBLISH event_id, observed_at, source dan data sensor
    opt Publish perangkat memakai QoS 1
        B-->>D: PUBACK penerimaan di broker
    end
    B->>S: Teruskan pesan telemetri
    S->>L: POST /api/telemetry/sensors dengan sensor_code dari topik
    alt Observasi valid
        L->>DB: Deduplikasi event_id dan simpan event baru
        opt Observasi baru mengubah kondisi operasional
            L->>DB: Perbarui status atau posisi sesuai jenis sensor
            opt Sesi perlu direncanakan ulang
                L->>W: Jadwalkan job parking
            end
        end
        L-->>S: HTTP 2xx, termasuk laporan duplikat jika sudah diproses
        S-->>B: ACK delivery jika QoS 1
    else HTTP 400 atau 422
        L-->>S: Payload ditolak
        S-->>B: ACK delivery jika QoS 1, catat penolakan
    else Kegagalan sementara atau respons HTTP lain
        L-->>S: Permintaan gagal
        Note over S,B: Subscriber tidak mengirim ACK
    end
    opt Ada job parking
        W->>F: Minta perhitungan rute dengan snapshot terbaru
        F-->>W: Slot dan rute atau NO_ROUTE
        W->>DB: Simpan revisi rute dan status sesi
    end
    U->>L: GET /api/parking/sessions/{session} dengan token
    L->>DB: Baca status sesi dan revisi
    L-->>U: Tampilkan keadaan terbaru
~~~

`MEASURED` dapat memulai perencanaan sesi yang menunggu di gerbang. LDR
memperbarui okupansi slot. `BLOCKED` atau `CLEAR` dapat memicu perhitungan ulang
sesi yang terdampak, sedangkan `PASSING` digunakan untuk melacak kendaraan
tanpa memblokir jalur. PUBACK dari EMQX ke perangkat mengonfirmasi penerimaan
oleh broker. Bukti bahwa observasi diterapkan dapat diperiksa di respons HTTP
ingest dan riwayat aplikasi. [Kode subscriber](../../algorithm/worker/subscriber.py)
· [Layanan ingest](../../backend/laravel/app/Services/SensorTelemetry.php)

## API pengguna

| Metode dan path | Fungsi |
| --- | --- |
| GET /api/parking/topology | Denah dan graf untuk tampilan web |
| POST /api/parking/sessions | Buat sesi anonim dengan `gate_code` |
| GET /api/parking/sessions/{session} | Ambil status dan revisi dengan bearer token sesi |
| POST /api/parking/sessions/{session}/position | Konfirmasi node dengan token sesi |
| DELETE /api/parking/sessions/{session} | Akhiri sesi dengan token sesi |
| GET /api/copilot/operational-summary | Ringkasan untuk operator terautentikasi |

[Rute API Laravel](../../backend/laravel/routes/api.php)

## Topologi dan identitas fisik

[Seeder demo](../../backend/laravel/database/seeders/SmartParkingTopologySeeder.php)
menyediakan skenario ringkas untuk menguji alur. [Seeder fasilitas](../../backend/laravel/database/seeders/RealTwoFloorGarageSeeder.php)
menyediakan dua lantai dan slot A–P. Seeder fasilitas mengganti data domain.
Pakai hanya pada basis data yang memang ditujukan untuk inisialisasi ulang.

Sebelum pemasangan, cocokkan label kabel US01–US20 dan L1/L2 LDR01–08 ke
kode sensor terdaftar, node atau slot, dan edge pada denah fasilitas.
Satu sensor gerbang di maket belum membuktikan metode pengukuran panjang yang
dibutuhkan backend. [Pemetaan hardware](../hardware/port-mapping.md)

## Uji integrasi

1. Jalankan demo lokal sesuai [README](../../README.md) dan periksa status `queue-worker` dengan `make status`. `make route-worker` tersedia jika perlu menjalankan worker di foreground.
2. Buat sesi di gerbang yang terdaftar. Kirim observasi panjang melalui simulator
   atau MQTT dan periksa revisi via API sesi.
3. Kirim okupansi slot dan halangan jalur dengan waktu baru. Cek perubahan yang
   relevan di panel operator dan revisi pengemudi.
4. Ulangi UUID yang sama untuk mengecek deduplikasi. Uji CLEAR atau AVAILABLE
   setelah kondisi terhalang agar pemulihan dapat diperiksa.
5. Ulangi dengan hardware fisik ketika firmware GPIO langsung tersedia.

Gunakan [contoh payload dan prosedur simulator](../agent-memory/roles/iot-realtime.md#uji-simulator-lokal).
