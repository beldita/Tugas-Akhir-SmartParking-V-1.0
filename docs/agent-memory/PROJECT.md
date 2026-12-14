# Peta sistem Smart Parking

## Struktur checkout

| Lokasi | Fungsi |
| --- | --- |
| [backend/laravel](../../backend/laravel) | Laravel 12, API, web Blade/Tailwind, konfigurasi, migrasi dan seeder PostgreSQL |
| [algorithm/parking_planner](../../algorithm/parking_planner) dan [algorithm/tests](../../algorithm/tests) | FastAPI stateless dan tes algoritma |
| [Prototipe Python](<../../algorithm/prototypes/single_floor>) | A*/Dijkstra, API, Streamlit, simulator, dan peta satu lantai. Keluaran runtime berada di `algorithm/runtime/single_floor/`. |
| [docker](../../docker) dan [docker-compose.yml](../../docker-compose.yml) | PHP-FPM, Nginx, Python, PostgreSQL, Redis dan EMQX |
| [Dokumen desain awal](<../../algorithm/prototypes/single_floor/docs>) | Arsitektur, kontrak integrasi, migrasi topologi, batas copilot dan log implementasi sebelumnya |

## Keputusan bersama

- Planner memakai prioritas kelas, rumus skor pemilihan slot, dan inti Dijkstra dari prototipe TA. FastAPI menghitung biaya akses pada graf Laravel dan mengembalikan rute ke slot yang dapat dijangkau.
- MVP menggunakan graf dua lantai dengan konektor ramp. Pertahankan prototipe satu lantai sebagai rujukan ketika mengintegrasikan logika.
- Laravel membentuk snapshot topologi dan halangan untuk dikirim ke FastAPI. PostgreSQL menyimpan data operasional yang persisten. Redis dapat digunakan untuk cache dan antrean.
- Akses pengemudi bersifat publik dan anonim. Pengemudi mengonfirmasi simpang terakhir untuk reroute. Operator autentikasi lewat Laravel, menggunakan UI Blade/Tailwind, dan mendapat copilot baca saja.
- Uji dengan simulasi MQTT sebelum integrasi perangkat fisik. Halangan dari sensor ultrasonik dipetakan ke edge graf.

## Status komponen

| Area | Tersedia | Pekerjaan berikutnya |
| --- | --- | --- |
| Routing | `POST /route-plans`, skor prototipe dan inti Dijkstra bersama, adapter Laravel dan reroute sesi | Tampilkan langkah dan transisi lantai melalui API sesi pada web |
| Topologi | Migrasi dan seeder demo dua lantai | Masukkan denah fasilitas, arah jalur, slot dan pemetaan sensor aktual |
| Telemetri | EMQX, subscriber MQTT, endpoint ingest, LDR dan ultrasonik demo, periode aktif serta riwayat event | Integrasi perangkat fisik dan konfigurasi sensor fasilitas |
| Sesi dan reroute | API sesi anonim, antrean `parking`, reservasi atomik, posisi terkonfirmasi, dan revisi rute | Sambungkan halaman web ke API sesi dan gunakan nomor revisi untuk pembaruan |
| Web | Halaman `/` navigasi pengemudi multi-lantai (SVG dinamis, konfirmasi simpang, polling ber-jitter, `?gate=...`, cache topologi Redis), `/preview` simulasi cepat, `GET /api/parking/topology`, serta panel operator `/operator` (login, dashboard IoT + copilot baca saja, dan editor parameter `/operator/topology`) | Uji browser ponsel end-to-end dengan simulator MQTT dan validasi denah fasilitas aktual (SP-06) |
| Copilot | Endpoint ringkasan operasional dengan middleware `auth` | Integrasikan ke UI operator dan verifikasi akses |

Snapshot ini mencakup perubahan lokal yang terlihat saat inspeksi. [Log](LOG.md) mencatat cakupan verifikasinya.
