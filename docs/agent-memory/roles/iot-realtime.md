# IoT dan realtime

Repo menyertakan [program Arduino sensor ultrasonik](../../../arduino/program_sensor_ultrasonik/program_sensor_ultrasonik.ino) dari commit GitHub `161f170`. Sinkronisasi `main` belum mencakup pengujian firmware pada perangkat.

## Subscriber dan ingest

EMQX di [Compose](../../../docker-compose.yml) meneruskan topik
`smart-parking/{site}/sensors/{sensorCode}/telemetry` QoS 1 ke
[subscriber MQTT](../../../algorithm/worker/subscriber.py). Site demo adalah
`demo`. Subscriber mengambil `sensor_code` dari topik dan mengirim data ke
`POST /api/telemetry/sensors`. Laravel menyimpan event dan menentukan efeknya
sesuai tipe sensor terdaftar.

| Sensor demo | Status atau nilai | Dampak |
| --- | --- | --- |
| `US-L1-ENTRY` | `MEASURED`, `length_m` positif | Memasangkan panjang ke sesi yang menunggu pada gerbang |
| `LDR-L1-B01`, `LDR-L2-A01` | `OCCUPIED` atau `AVAILABLE` | Memperbarui okupansi fisik slot |
| `US-L1-J1` | `CLEAR` atau `BLOCKED` | Memperbarui kondisi ramp yang dipetakan di seeder |

Kirim UUID baru untuk setiap observasi dan gunakan UUID yang sama ketika
mengulang pengiriman. Gunakan `observed_at` ISO 8601 dengan zona waktu.
Event terlambat tercatat untuk audit. Observasi dengan waktu sama mengikuti
event pertama yang sudah diterapkan. Ruas tetap terblokir selama periode
aktif sensor mana pun masih menandainya `BLOCKED`.

Subscriber memberi ACK setelah HTTP sukses atau validasi payload permanen
gagal. Gangguan sementara membiarkan broker mengirim ulang pesan QoS 1.
Jika `PARKING_TELEMETRY_TOKEN` dipakai, samakan nilai di konfigurasi Laravel
dan environment proses Compose. Subscriber meneruskannya melalui
`X-Parking-Telemetry-Token`.

## Uji simulator lokal

Setelah migrasi dan seed, jalankan `docker compose up -d --build --no-deps mqtt-subscriber`
jika EMQX dan web sudah berjalan. Jalankan `make route-worker` di terminal
terpisah untuk mengerjakan antrean `parking`. Broker host tersedia di
`127.0.0.1:1884`, sedangkan perangkat dapat memakai IP LAN mesin Docker
dengan port yang sama sesuai `PARKING_MQTT_BIND`.

1. Buka sesi untuk `L1-ENTRY` lewat API navigasi. Kirim pembacaan panjang
   sesudah sesi dibuka.
2. Untuk membuat payload simulator dengan UUID dan waktu baru:

   ```sh
   python3 -c 'import json,uuid,datetime; print(json.dumps(dict(event_id=str(uuid.uuid4()), source="simulator", status="MEASURED", length_m=5.2, observed_at=datetime.datetime.now(datetime.timezone.utc).isoformat())))' |
     mosquitto_pub -h 127.0.0.1 -p 1884 -q 1 -t smart-parking/demo/sensors/US-L1-ENTRY/telemetry -s
   ```

3. Baca revisi melalui API sesi. Ulangi dengan sensor jalur berstatus
   `BLOCKED` atau sensor slot berstatus `OCCUPIED`. Sertakan bearer token
   sesi saat membaca atau mengonfirmasi simpang.

Web pengemudi nanti membaca revisi dari API. Reverb dan perangkat fisik
mengikuti tahap berikutnya. Lihat [kontrak sesi](backend-data.md).
