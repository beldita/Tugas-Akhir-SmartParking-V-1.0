# Smart Parking

Sistem parkir gedung dua lantai. Laravel menyediakan halaman pengemudi dan
meneruskan kondisi parkiran ke FastAPI. FastAPI memakai rumus pemilihan slot
dan inti Dijkstra dari prototipe satu lantai.

## Struktur proyek

| Lokasi | Fungsi |
| --- | --- |
| [backend/laravel](backend/laravel) | Aplikasi Laravel, API, halaman Blade, migrasi, dan seed PostgreSQL |
| [algorithm/parking_planner](algorithm/parking_planner) | Layanan FastAPI dan logika pemilihan slot serta rute |
| [algorithm/prototypes/single_floor](algorithm/prototypes/single_floor) | Prototipe TA, simulator, Streamlit, dan tes skenario |
| [algorithm/tests](algorithm/tests) | Tes planner aktif |
| algorithm/runtime/single_floor | Snapshot, log, dan PID lokal yang diabaikan Git |
| `tidak_terpakai_sementara/` | Karantina lokal untuk artefak yang sudah terbukti lepas dari alur aktif |
| [docker](docker) | Definisi image dan konfigurasi Nginx |
| [docs/development](docs/development) | Panduan setup, rencana induk, dan checklist tiap tahap |
| [docs/deployment](docs/deployment/README.md) | Panduan deploy Windows/Linux (Docker & Podman), backup, dan tunneling Pangolin |
| [docs/agent-memory](docs/agent-memory) | Memo teknis dan bukti verifikasi |

Folder karantina muncul setelah ada artefak yang dipindahkan. Isinya diabaikan
Git dan memiliki daftar asal file. Dependensi terpasang dan keluaran runtime
yang masih dipakai berada di direktori aplikasi masing-masing.

## Jalankan demo

Siapkan Docker Compose, Make, Python, Node.js, dan npm. Dari root repo:

```sh
make dev
make seed-demo
make check
make smoke
```

Buka `http://localhost:8100/` dan masukkan panjang kendaraan untuk mendapat
preview slot dan urutan simpang. FastAPI tersedia di
`http://localhost:8101/health`. Lihat [panduan pengembangan](docs/development/README.md)
untuk konfigurasi lokal dan [rencana induk](docs/development/SMART_PARKING_MASTER_PLAN.md)
untuk status sesi pengemudi, MQTT, dan denah indoor.
