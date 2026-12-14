# Backend Smart Parking

Laravel membaca topologi, status slot, dan kondisi ruas dari PostgreSQL.
`ParkingRoutePlanner` meneruskan snapshot itu ke FastAPI. Halaman pengemudi di
`/` meminta preview rute berdasarkan panjang kendaraan.

## Peta kode

- `app/Http/Controllers/` dan `routes/` memuat halaman serta endpoint HTTP.
- `app/Services/ParkingRoutePlanner.php` membentuk permintaan ke planner.
- `database/migrations/` dan `database/seeders/` menyiapkan skema serta denah demo.
- `resources/views/parking/` memuat halaman pengemudi Blade.
- `storage/` menyimpan data runtime Laravel. Composer dan npm memasang dependensi
  lokal di `vendor/` dan `node_modules/`.

Jalankan `make dev`, `make seed-demo`, `make test-laravel`, dan `make smoke`
dari root repo. Nama variabel konfigurasi ada di `.env.example`. Lihat
[panduan pengembangan](../../docs/development/README.md) untuk port dan
[catatan backend](../../docs/agent-memory/roles/backend-data.md) untuk integrasi.
