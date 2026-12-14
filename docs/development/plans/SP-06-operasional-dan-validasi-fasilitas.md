# SP-06 — Operasional dan validasi fasilitas

**Peran** Backend, Frontend, Routing, IoT, dan QA · **Dependensi** SP-05 · [Rencana induk](../SMART_PARKING_MASTER_PLAN.md)

## Langkah kerja

- [ ] Buat login dan dashboard operator. Tampilkan kondisi slot, halangan, waktu observasi sensor, serta riwayat revisi. Batasi dashboard dan endpoint ringkasan copilot ke operator berwenang. Uji akses operator dan pengemudi, termasuk pembatasan aksi tulis pada copilot.
- [ ] Setelah denah dan inventaris sensor tersedia, petakan lantai, simpang, arah ruas, ramp, dimensi slot, serta pemetaan sensor. Validasi kode unik, konektivitas, arah jalur, skala jarak, dan keterjangkauan slot dari gerbang.
- [ ] Siapkan denah aktual sebagai revisi terpisah. Jalankan terlebih dahulu pada lingkungan uji, lalu buktikan simulasi MQTT untuk slot kosong atau terisi, perpindahan lantai, rute alternatif, dan keadaan tanpa rute.
- [ ] Catat hasil akses operator dan simulasi denah. Jika data fasilitas belum tersedia, catat kebutuhan yang konkret dan lanjutkan pekerjaan dashboard yang independen. Jadikan hasil validasi dasar untuk kalibrasi dan uji perangkat fisik.

## Kriteria selesai

Dashboard dan batas akses operator lulus. Simulasi denah aktual membuktikan pemetaan sensor dan jalur sesuai rancangan. Catat bukti di [log proyek](../../agent-memory/LOG.md).
