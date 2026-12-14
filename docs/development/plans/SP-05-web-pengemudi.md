# SP-05 — Web pengemudi

**Peran** Frontend dan Backend · **Dependensi** SP-04 · [Rencana induk](../SMART_PARKING_MASTER_PLAN.md)

## Langkah kerja

- [x] Buat halaman pengemudi dengan Blade dan Tailwind. Mulai sesi dari gerbang dan simpan token di sesi browser. Tampilkan status menunggu pengukuran, perhitungan, rute tersedia, dan kondisi tanpa rute.
- [x] Gambar denah indoor per lantai dari koordinat API. Tampilkan garis rute, simpang terakhir yang dikonfirmasi, arah ke ramp, dan label slot. Sediakan pemilih lantai serta aksi konfirmasi simpang yang dapat dipakai di ponsel.
- [x] Baca revisi terbaru lewat polling selama sesi aktif. Perbarui tujuan atau garis rute ketika nomor revisi berubah. Tampilkan keadaan koneksi putus, sesi kedaluwarsa, dan kegagalan planner.
- [ ] Uji di browser berukuran ponsel. Jalankan skenario lintas lantai, konfirmasi simpang, lalu picu perubahan sensor dari simulator. Cocokkan tampilan dengan revisi di Laravel.

## Kriteria selesai

Dalam satu demo, pengemudi dapat membuka sesi, mengikuti rute dua lantai, mengonfirmasi simpang, dan melihat pembaruan rute atau tujuan. Catat hasil di [memo Frontend](../../agent-memory/roles/frontend.md) dan [log proyek](../../agent-memory/LOG.md).
