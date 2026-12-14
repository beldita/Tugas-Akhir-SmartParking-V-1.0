# Pengembangan Smart Parking

[README proyek](../../README.md) memetakan struktur repo. [AGENTS.md](../../AGENTS.md) memuat panduan kerja agent. Gunakan [rencana induk Smart Parking](SMART_PARKING_MASTER_PLAN.md) untuk melihat status dan membuka checklist tiap tahap. Baca [status proyek](../agent-memory/PROJECT.md) serta memo komponen yang terdampak. [Backlog eksekusi](BACKLOG.md) memuat konteks teknis dan dependensi.

## Menjalankan proyek

Dari root repo, gunakan Docker dengan Compose, GNU Make, Node.js/npm untuk aset, Python 3 untuk tes routing, dan curl untuk pemeriksaan HTTP.

```sh
make dev
make seed-demo
make smoke
```

Untuk mencoba perhitungan rute, masukkan panjang kendaraan di [web Laravel](http://localhost:8100/) dan [kesehatan FastAPI](http://localhost:8101/health). `make dev` membuat konfigurasi lokal dari contoh bila diperlukan, membangun dan menjalankan layanan, memasang dependensi, mengisi `APP_KEY` yang kosong, menerapkan migrasi, dan membangun aset. Periksa konfigurasi database di `backend/laravel/.env` jika sudah ada. `make seed-demo` mengisi graf dua lantai dengan seeder khusus topologi.

Compose memakai proyek `smartparking-bela` dengan volume sendiri. Publikasi port host dapat diatur dengan `PARKING_WEB_PORT`, `PARKING_PLANNER_PORT`, `PARKING_MQTT_PORT`, `PARKING_MQTT_WS_PORT`, dan `PARKING_EMQX_DASHBOARD_PORT`. Pada Linux, Laravel memakai UID/GID `1000:1000` untuk menulis ke bind mount. Sesuaikan `PARKING_UID` dan `PARKING_GID` bila berbeda dari pemilik checkout.

Image FastAPI memuat source `algorithm/parking_planner/` dan dapat berjalan mandiri. Compose pengembangan memasang folder source itu untuk reload. Log, PID, dan snapshot JSON [prototipe](<../../algorithm/prototypes/single_floor/README.md>) tersimpan di `algorithm/runtime/single_floor/`.

| Kebutuhan | Perintah |
| --- | --- |
| Melihat opsi yang tersedia | `make` |
| Melanjutkan sesi dengan dependensi yang sudah terpasang | `make up` |
| Menerapkan migrasi baru | `make migrate` |
| Membangun ulang aset atau menjalankan Vite | `make assets` atau `make assets-watch` |
| Memeriksa routing dan konfigurasi Compose tanpa daemon | `make check` |
| Menjalankan tes Laravel dengan dependensi terpasang | `make test-laravel` |
| Memeriksa akses HTTP web dan planner | `make smoke` |
| Memproses perencanaan ulang sesi pengemudi | `make route-worker` |
| Mendiagnosis layanan yang gagal | `make status` dan `make logs` |

`make smoke` mengecek keterjangkauan HTTP. Gunakan [memo DevOps dan QA](../agent-memory/roles/devops-qa.md) untuk menentukan pemeriksaan PostgreSQL, ingest, dan proses lintas layanan yang relevan.

Gunakan [contoh MQTT demo](../agent-memory/roles/iot-realtime.md) dan
[kontrak API sesi](../agent-memory/roles/backend-data.md) untuk menguji SP-04.

## Menyiapkan perubahan kode

1. Baca area tugas pada [indeks peran](../agent-memory/README.md) dan lihat `git status --short`. Gunakan sumber di checkout aktif untuk memastikan kontrak, nama file dan tes yang berlaku.
2. Temukan entry point yang dipakai pengguna atau layanan. Untuk tugas lintas komponen, tentukan payload dan respons dari komponen pemilik kontrak sebelum mengubah konsumennya.
3. Kerjakan satu alur yang dapat diuji. Gunakan seeder demo untuk alur dua lantai dan prototipe untuk membandingkan perilaku routing. Bila model data berubah, uji migrasi dengan data yang telah ada.
4. Jalankan tes yang terkait, lalu uji lewat entry point normal. Bedakan pemeriksaan konfigurasi, unit, HTTP, dan integrasi saat mencatat hasil.
5. Perbarui memo untuk kontrak atau keputusan yang berubah. Catat bukti verifikasi dan hambatan di [log proyek](../agent-memory/LOG.md).

Untuk serah terima, tulis tujuan dan kriteria selesai, file yang berubah, dampak pada komponen lain, perintah dan hasil tes, serta pekerjaan yang masih tertunda. Sertakan contoh payload bila kontraknya berubah.
