# Integrasi MQTT dan API

Kontrak ini mengikuti [consumer PHP Laravel](../../backend/laravel/app/Console/Commands/ConsumeMqttTelemetry.php), [controller telemetri](../../backend/laravel/app/Http/Controllers/SensorTelemetryController.php), dan [rute API](../../backend/laravel/routes/api.php) pada checkout ini.

## Identitas dan transport

- Broker internal Compose adalah `emqx:1883`. Pada development dan pre-production, ESP32 memakai alamat IP LAN mesin Docker pada TCP `1883` jika jaringan dan deployment membukanya.
- Setiap node ESP32 memakai ID klien unik, termasuk A, A-J, B dan B-J pada rancangan referensi. Publikasikan setiap sensor ke `smart-parking/{site}/sensors/{sensorCode}/telemetry`.
- Consumer subscribe ke `smart-parking/+/sensors/+/telemetry` dengan **QoS 0** dan memakai clean session. Publish QoS 1 dari ESP32 masih memberikan ACK pada hop ESP–broker, tetapi tidak menaikkan QoS delivery subscriber ini atau menjamin event tersimpan.
- Isi `sensor_code` dalam JSON, sebab consumer meneruskan payload apa adanya. Samakan kode tersebut dengan bagian sensor pada topik. Pergantian hostname broker dilakukan melalui `MQTT_HOST` dan `MQTT_PORT`.
- Consumer menyusun URL HTTP dari `APP_URL` dengan suffix `/api/telemetry/sensors`. Dari container consumer, pastikan alamat tersebut dapat dijangkau. Jangan gunakan `localhost` jika yang dituju adalah container Nginx lain.
- Production Compose tidak memetakan port EMQX ke host. Akses broker dari ESP di jaringan luar Compose perlu dirancang dan diuji di deployment. Konfigurasi autentikasi, TLS, dan batas akses perlu ditetapkan sebelum broker dibuka untuk perangkat.

## Payload yang diterima saat ini

~~~json
{
  "event_id": "9de65c95-272d-43e2-9c5f-ce417298add5",
  "sensor_code": "OBS-L1-J1",
  "status": "BLOCKED",
  "blocked_edge_codes": ["J1-RAMP"],
  "observed_at": "2026-11-08T10:15:00Z"
}
~~~

Contoh topik adalah `smart-parking/demo/sensors/OBS-L1-J1/telemetry`. Keluarkan UUID unik per observasi dan pertahankan UUID ketika mengirim ulang event yang sama. Timestamp di contoh statis untuk dokumentasi. Firmware memakai waktu pengukuran aktual dengan zona waktu, misalnya UTC.

| Bidang | Aturan |
| --- | --- |
| `event_id` | Wajib UUID. UUID yang sudah tercatat menghasilkan respons `duplicate`. |
| `sensor_code` | Wajib string. Cocokkan dengan label sensor yang didefinisikan untuk integrasi fisik. |
| `status` | Wajib salah satu dari `AVAILABLE`, `OCCUPIED`, `CLEAR`, `BLOCKED`. |
| `observed_at` | Wajib tanggal valid. Waktu yang lebih lama atau sama dengan periode aktif disimpan sebagai event tanpa mengganti periode aktif. |
| `blocked_edge_codes` | Array opsional. Untuk reroute yang berfungsi, isi edge aktif yang benar saat `BLOCKED`. Controller ini tidak memvalidasi setiap ID edge terhadap topologi. |

Untuk LDR, gunakan kode sensor sendiri serta `OCCUPIED` atau `AVAILABLE`; hasilnya menjadi event/periode sensor. Integrasi yang menulis okupansi ke `parking_slots` belum ada pada checkout ini. Ultrasonik jalur memakai `CLEAR` atau `BLOCKED`. Ultrasonik palang saat ini dapat digunakan pada kontrol lokal hardware. Status `MEASURED` dan field panjang kendaraan belum menjadi kontrak ingest. Sesi menerima dimensi kendaraan dari permintaan pengemudi.

## Alur ingest

~~~mermaid
flowchart TD
    E["ESP publish JSON pada topik sensor"]
    M["EMQX meneruskan ke consumer MQTT"]
    H["Consumer POST JSON ke Laravel"]
    V{"Payload valid?"}
    D{"UUID sudah tercatat?"}
    S["Simpan sensor_events"]
    T{"Waktu observasi lebih baru?"}
    P["Tutup periode lama dan buka periode baru"]
    B{"Status BLOCKED?"}
    R["Periksa sesi ACTIVE yang terdampak"]
    W["Broadcast status ke operator"]
    A["202 accepted"]
    E --> M --> H --> V
    V -->|"Tidak"| X["422 JSON validation error"]
    V -->|"Ya"| D
    D -->|"Ya"| Y["200 duplicate"]
    D -->|"Tidak"| S --> T
    T -->|"Tidak"| A
    T -->|"Ya"| P --> B
    B -->|"Ya"| R --> W
    B -->|"Tidak"| W
    W --> A
~~~

Gunakan header `Accept: application/json` untuk observasi HTTP langsung dan pemeriksaan respons JSON. Consumer tidak memiliki mekanisme eksplisit untuk menilai respons HTTP dan mengirim ulang kegagalan ingest. Verifikasi penerimaan end-to-end melalui DB atau dashboard, terutama saat jaringan tidak stabil.

## Endpoint aplikasi

| Metode dan endpoint | Pemanggil | Kontrak ringkas |
| --- | --- | --- |
| `POST /api/telemetry/sensors` | Consumer atau uji integrasi | Payload pada tabel ingest, sukses baru `202`, event duplikat `200`. |
| `POST /api/parking-sessions` | UI atau klien driver | `vehicle_type`, `length_m`, `width_m`, `origin_node_id` opsional. Respons JSON `201` berisi sesi dan revisi. Route web setara mengarahkan form ke halaman sesi. |
| `GET /api/parking-sessions/{token}` | Klien driver | Detail sesi, rute, node, edge, slot, dan riwayat revisi. Token sesi yang tidak ditemukan memberi `404`. |
| `GET /api/operational-state` | Operator login | Status slot dan 10 event terakhir. |
| `GET /api/copilot/operational-summary` | Operator login | Ringkasan jumlah rute aktif dan slot tersedia. |
| `GET /health` pada FastAPI | Pemeriksaan layanan | Respons sederhana `{"status":"ok"}`. |
| `POST /route-plans` pada FastAPI | Laravel | Snapshot graf dan kendaraan, hasil `SUCCESS`/ `NO_ROUTE`. |
| `POST /route-paths` pada FastAPI | Laravel | Snapshot graf, origin dan target node, hasil lintasan Dijkstra atau `NO_ROUTE`. |

Skema request FastAPI ditetapkan di [algorithm/app/main.py](../../algorithm/app/main.py). Endpoint telemetri pada rute checkout ini tidak diberi middleware auth pada deklarasinya. Tentukan pembatasan akses deployment sebelum port HTTP dibuka ke jaringan yang tidak tepercaya.
