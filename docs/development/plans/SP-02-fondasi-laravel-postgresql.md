# SP-02 — Fondasi Laravel dan PostgreSQL

**Peran** Backend/Data, DevOps dan QA · **Dependensi** SP-00 · [Rencana induk](../SMART_PARKING_MASTER_PLAN.md)

## Langkah kerja

- [x] Periksa konfigurasi database Laravel dan proyek Compose. Siapkan dependensi, `APP_KEY`, migrasi normal, dan aset melalui resep `dev`.
- [x] Jalankan `make seed-demo` dua kali. Verifikasi seeder bisa diulang dan menghasilkan dua lantai, `L1-ENTRY`, ramp, `L2-A01`, dan sensor demo. Gunakan tipe kendaraan fixture yang cocok dengan kelas slot pada checkout aktif.
- [x] Panggil `ParkingRoutePlanner` dari Laravel dengan PostgreSQL dan FastAPI di Compose. Pada fixture dengan satu konektor ke satu slot yang cocok, pastikan rute tersedia saat ramp terbuka dan `NO_ROUTE` saat ramp diblokir. Buat kondisi blokir pada database uji terpisah.
- [x] Jalankan `make test-laravel` dan `make smoke`. Catat status migrasi, hasil tes Laravel, serta respons planner, lalu perbarui [memo Backend/Data](../../agent-memory/roles/backend-data.md).

## Kriteria selesai

Laravel dan FastAPI merespons, migrasi tercatat, seed dapat diulang, serta Laravel menghasilkan rute lintas lantai dan `NO_ROUTE` pada dua skenario fixture.

## Bukti

Lihat [hasil SP-02](../../agent-memory/LOG.md#2026-12-13--sp-02-fondasi-laravel-dan-postgresql). Pengujian mencakup kondisi ramp terbuka, terblokir, dan kembali tersedia setelah periode blokir berakhir.
