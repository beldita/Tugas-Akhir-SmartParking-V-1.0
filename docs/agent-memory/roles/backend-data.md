# Backend dan data

- Mulai dari [rute API](../../../backend/laravel/routes/api.php), [migrasi dan seeder](../../../backend/laravel/database), serta [ParkingRoutePlanner](../../../backend/laravel/app/Services/ParkingRoutePlanner.php).
- Pisahkan event sensor yang masuk, periode status aktif, dan revisi rute yang digunakan sesi. Periode aktif menggunakan `valid_until IS NULL`. Detail ingest ada di [memo IoT](iot-realtime.md).
- Planner membaca versi topologi aktif dari `topology_revisions`, mengambil node, edge dan slot, lalu memetakan kode edge pada periode `BLOCKED` menjadi ID edge. Tujuan HTTP dikonfigurasi dengan `PARKING_ALGORITHM_URL`. Periksa [kontrak FastAPI](routing.md) sebelum mengubah payload.
- Query graf saat ini mengambil seluruh tabel node, edge dan slot. Verifikasi isolasi snapshot lintas revisi sebelum menambah topologi yang hidup berdampingan.
- Skema `route_sessions` dan `route_revisions` tersedia. Hubungkan lifecycle sesi anonim dan simpan hasil perencanaan ketika membuat alur pengguna. Gunakan identitas sesi anonim bersama simpang terakhir yang dikonfirmasi pengguna.
- Verifikasi migrasi dan seeder di PostgreSQL, respons planner melalui Laravel, serta periode sensor dan revisi yang benar-benar tersimpan. Gunakan [memo DevOps dan QA](devops-qa.md) untuk pemeriksaan lintas layanan.
- SP-02 memverifikasi migrasi, seed dua kali, dan rute demo 32 m dari `L1-ENTRY` ke `L2-A01` untuk tipe `CAR`. Uji kondisi ramp terbuka, terblokir, dan pemulihan memakai database PostgreSQL terpisah. [Bukti SP-02](../LOG.md#2026-12-13--sp-02-fondasi-laravel-dan-postgresql)
- SP-03 menambahkan kelas slot yang nullable, mengonversi slot seed lama yang cocok dengan konfigurasi demo, dan menambahkan slot demo lantai satu. Preview web mengklasifikasikan panjang kurang dari 5 m sebagai `SMALL` dan mulai 5 m sebagai `LARGE`. Lebar 2 m dan 3 m adalah asumsi demo. Pemanggil lama dengan tipe `CAR` tetap dapat memakai slot demo `L2-A01`.

- Reset pengaturan operator menetapkan ambang batas `SMALL` sampai 10 m inklusif (`<= 10 m`), `LARGE` di atas 10 m sampai 20 m inklusif (`> 10 m` s.d. `20 m`), dan asumsi lebar 5 m untuk kedua kelas kendaraan. Saat reset, standar slot SMALL menjadi 10 × 5 m dan LARGE menjadi 20 × 5 m. Transaksi mengonversi slot MEDIUM lama ke SMALL.

## API sesi pengemudi

- `POST /api/parking/sessions` menerima `gate_code`, misalnya `L1-ENTRY`. Respons 201 berisi ID sesi dan token anonim. Gerbang yang sudah menunggu kendaraan memberi 409.
- `GET /api/parking/sessions/{id}` membaca status dan revisi terbaru. `POST /api/parking/sessions/{id}/position` menerima `node_code` simpang berikutnya atau simpang terakhir yang sama. `DELETE /api/parking/sessions/{id}` mengakhiri sesi dan melepas slot. Kirim `Authorization: Bearer <token>` pada ketiga endpoint ini.
- Status yang dipakai web adalah `WAITING_FOR_MEASUREMENT`, `PENDING`, `SUCCESS`, `NO_ROUTE`, `PLANNER_UNAVAILABLE`, `EXPIRED`, dan `ENDED`. Token dikembalikan ketika sesi dibuat. Revisi memuat nomor, alasan, tujuan, jarak, urutan simpang beserta koordinat dan lantai, ruas, ruas terblokir, dan transisi lantai.
- [DriverNavigation](../../../backend/laravel/app/Services/DriverNavigation.php) menggunakan penguncian revisi topologi aktif untuk menserialkan alokasi slot dan penerapan sensor pada demo. Indeks unik PostgreSQL menjaga satu sesi menunggu per gerbang dan satu sesi per slot. Penahanan dan okupansi disimpan terpisah. Koneksi database menggunakan UTC agar masa sesi dihitung konsisten. Satu revisi aktif selama sesi berlangsung adalah asumsi demo.
- `make route-worker` memproses job di antrean database `parking`. Revisi sebelumnya tetap tersedia jika FastAPI gagal sementara. Worker mencoba ulang sesuai backoff job. [Log verifikasi](../LOG.md#2026-12-13--sp-04-sesi-mqtt-dan-reroute)
