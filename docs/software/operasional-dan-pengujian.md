# Operasional dan pengujian

## Profil Compose

| Profil | File | Akses host secara default |
| --- | --- | --- |
| Development | [docker-compose.yml](../../docker-compose.yml) | Nginx `8000`, FastAPI `8001`, Reverb `8080`, EMQX MQTT `1883`, MQTT WS `8083`, dashboard EMQX `18083`, PostgreSQL `5433`, Redis `6379`. |
| Pre-production lokal | [docker-compose.preprod.yml](../../docker-compose.preprod.yml) | Nginx `8000`, Reverb `8080`, EMQX MQTT `1883`, dashboard EMQX `18083`. |
| Production | [docker-compose.prod.yml](../../docker-compose.prod.yml) | Caddy `80/443`. Broker, DB, Redis, Laravel, Nginx, Reverb, dan FastAPI berjalan pada jaringan Compose. Caddy mengarahkan `/app/*` ke Reverb dan HTTP lain ke Nginx. |

Periksa tabrakan port ketika menjalankan lebih dari satu checkout. Gunakan direktori kerja yang benar dan jangan menggunakan kredensial contoh development untuk deployment. Ikuti [README proyek](../../README.md) untuk prasyarat, build aset dan dependensi, serta [runbook lama](../RUNBOOK.md) untuk perintah operasional.

## Pemeriksaan development

Dari root repo pada lingkungan development yang sudah disiapkan:

~~~sh
docker compose config --services
make dev
make status
curl -fsS http://localhost:8001/health
docker compose logs --tail=50 mqtt-consumer laravel reverb
~~~

`make dev` menyiapkan env lokal jika belum ada, menjalankan Compose dan migrasi. Jalankan `make seed` hanya pada lingkungan demo yang memang boleh diisi ulang. Seeder dapat mengembalikan status slot demo ke `AVAILABLE`.

Untuk menguji simulator di dalam jaringan Docker:

~~~sh
docker compose exec -e MQTT_HOST=emqx algorithm python simulator_mqtt.py
~~~

Setelah publish, cek event muncul di database atau dashboard operator. Broker yang menerima pesan belum membuktikan Laravel menyimpan event. Simulasi bawaan mengirim `BLOCKED` untuk `J1-RAMP`, dan membuka blokir memerlukan observasi baru yang sesuai, misalnya `CLEAR` dari kode sensor yang sama.

## Uji perangkat dan integrasi

| Uji | Langkah dan bukti yang diharapkan |
| --- | --- |
| Sensor dan wiring | Ikuti tabel uji [hardware](../hardware/arsitektur-dan-flowchart.md). Uji jalur TRIG/ECHO, LED per slot, LDR, koneksi local, dan brownout servo. |
| Dua node independen | Gunakan ID klien berbeda dan sensor berbeda. Putuskan koneksi satu node dan pastikan node lain masih menghasilkan telemetri. |
| MQTT ke database | Kirim event dengan UUID baru. Cari UUID di `sensor_events` dan cek periode aktif. Kirim ulang UUID yang sama lalu pastikan event tidak berlipat. |
| Observasi terlambat | Setelah observasi baru diproses, kirim observasi lebih tua dengan UUID berbeda. Event sejarah boleh bertambah dan periode aktif tetap yang terbaru. |
| Slot dan LED | Cocokkan LDR dengan indikator lokal. Untuk uji tampilan 16 slot, siapkan topologi fisik dan integrasi yang menerjemahkan periode LDR ke status slot. Demo repo hanya mempunyai empat slot. |
| Reroute | Buat skenario dengan rute yang melewati edge tertentu dan sesi berstatus `ACTIVE`. Kirim `BLOCKED`, lalu cek hasil revisi serta event WebSocket. Catat kesenjangan `SUCCESS`/ `ACTIVE` pada [arsitektur](arsitektur.md). |
| WebSocket | Buka halaman pengemudi dan operator, periksa koneksi Reverb serta auth channel operator, dan amati pemuatan ulang saat event terbit. |

## Diagnosis cepat

| Gejala | Pemeriksaan |
| --- | --- |
| ESP terhubung Wi-Fi tetapi broker gagal | Periksa IP host, port profil Compose, firewall, dan apakah broker memang diekspos ke jaringan perangkat. |
| Broker menerima MQTT tetapi database kosong | Periksa wildcard topic, `sensor_code` di JSON, kesiapan consumer, URL `APP_URL` dari container, dan respons endpoint telemetri. |
| LDR tercatat tetapi slot tidak berubah | Ingest saat ini menulis event dan periode sensor. Sinkronisasi status slot perlu dikerjakan pada backend dan dipetakan per sensor. |
| Sesi tetap memakai jalur lama | Periksa kode edge dan arahnya, waktu event, riwayat revisi, status sesi, serta keterjangkauan FastAPI. |
| Database berubah tetapi browser tidak refresh | Periksa Reverb dan alamat WebSocket pada build frontend, khususnya perbedaan alamat internal dengan alamat yang dapat dicapai browser. |

Repo menyediakan [tes PHPUnit fitur](../../backend/laravel/tests/Feature) dan [tes routing Python](../../algorithm/tests). Skrip [verify-smart-parking.sh](../../scripts/verify-smart-parking.sh) memakai `migrate:fresh --seed` dan mengubah file env di lingkungan Laravel. Gunakan skrip itu hanya pada stack dan database disposable. Pengujian dalam dokumen ini adalah prosedur verifikasi, bukan hasil pengujian yang dilakukan saat dokumen disusun.
