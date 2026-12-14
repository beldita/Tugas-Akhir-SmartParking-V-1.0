# DevOps dan QA

[Compose utama](../../../docker-compose.yml) memakai proyek `smartparking-bela`. Port host default adalah 8100 untuk Nginx, 8101 untuk FastAPI, 1884 untuk MQTT, 8085 untuk WebSocket MQTT, dan 18084 untuk dashboard EMQX. Jaringan Compose menyediakan `postgres:5432`, `redis:6379`, `emqx:1883`, dan `http://algorithm:8001` bagi layanan internal. PostgreSQL dan Redis tidak memerlukan port host.

## Startup lokal

Ikuti [panduan pengembangan](../../development/README.md) untuk startup dan seed demo. Periksa [contoh env](../../../backend/laravel/.env.example) jika perlu menyesuaikan konfigurasi lokal.

Image FastAPI membawa source `algorithm/parking_planner/`. Compose memasang folder itu saja dalam mode baca dan mengaktifkan reload untuk pengembangan. Daftar file yang boleh masuk konteks build ada di [Dockerfile.dockerignore](../../../docker/python/Dockerfile.dockerignore).

[Dockerfile planner](../../../docker/python/Dockerfile) menjalankan `parking_planner.main:app` dan dipakai saat menggabungkan perubahan program sensor ultrasonik ke `main`. [Hasil verifikasi](../LOG.md#2026-12-14--sinkronisasi-main-dengan-github)

Jika layanan Compose yang sesuai sudah berjalan dan sehat, `make -o up dev` menjalankan instalasi dependensi, pembuatan kunci bila kosong, migrasi, dan aset tanpa memanggil target `up`. Ini jalur yang diverifikasi pada SP-02 dengan container PHP yang sudah tersedia. [Bukti SP-02](../LOG.md#2026-12-13--sp-02-fondasi-laravel-dan-postgresql)

## Verifikasi

- Jalankan `make check` dan `make test-laravel` setelah dependensi PHP terpasang. Tes bawaan Laravel mencakup contoh dasar. Jalankan `make check` tanpa container bila hanya memerlukan tes Python dan validasi Compose.
- Gunakan `make smoke` untuk mengecek akses HTTP, lalu `make status` dan `make logs` jika gagal. Uji planner FastAPI dengan snapshot demo dan uji ingest Laravel dengan sensor dari seeder.
- Uji EMQX dengan [publish dan subscribe MQTT](iot-realtime.md). Gunakan `docker compose exec -T emqx /opt/emqx/bin/emqx ctl status` untuk status broker dan `docker compose exec -T redis redis-cli ping` untuk Redis.
- Saat subscriber, sesi dan Reverb tersedia, uji simulasinya dari publish MQTT hingga UI. Bandingkan periode sensor aktif, respons planner, dan revisi rute yang tersimpan.
- Simpan perintah, hasil, dan cakupan yang belum diuji di [log](../LOG.md).
