# Smart Parking

Sistem parkir dua lantai dengan navigasi pengemudi, pemantauan operator, dan
telemetri sensor. Laravel dan PostgreSQL mengelola kondisi parkir. FastAPI
memilih slot dan menghitung rute. EMQX menerima observasi perangkat melalui MQTT.

## Mulai dari sini

| Tujuan | Panduan |
| --- | --- |
| Jalankan demo lokal | [Persiapan dan pengujian](docs/development/README.md) |
| Pahami alur pengemudi, operator, dan sensor | [Use case dan flowchart](docs/software/alur-pengguna.md) |
| Integrasikan perangkat atau simulator | [Kontrak MQTT dan API](docs/software/integrasi.md) |
| Lihat jaringan dan graf dua lantai | [Topologi fasilitas](docs/software/topologi.md) |
| Uji perangkat dan kendali LED | [Operasi IoT](docs/software/operasi-iot.md) |
| Pelajari basis data | [ERD, kamus data, dan constraint PostgreSQL](docs/software/basis-data.md) |
| Rancang skematik perangkat | [Dokumentasi hardware](docs/README.md#hardware) |
| Deploy dan pelihara aplikasi | [Panduan deployment](docs/deployment/README.md) |

## Jalankan di komputer lokal

Siapkan Docker dengan Compose v2, GNU Make, Python, Node.js dan npm. Dari root proyek:

```sh
make dev
make seed-demo
make check
make smoke
```

Buka [halaman pengemudi](http://localhost:8100/), [preview perhitungan rute](http://localhost:8100/preview) atau [login operator](http://localhost:8100/operator/login).
FastAPI menyediakan [endpoint kesehatan](http://localhost:8101/health).
Untuk menjalankan sesi navigasi, pastikan layanan `queue-worker` aktif dan
gunakan simulasi pengukuran gerbang sesuai [panduan integrasi](docs/software/integrasi.md).

Gunakan database lokal kosong untuk seed. Seeder fasilitas 16 slot melalui
`make seed-garage` mengganti data topologi dan menghapus histori domain.
Lihat [topologi fasilitas](docs/software/integrasi.md#topologi-dan-identitas-fisik).

## Struktur proyek

| Lokasi | Fungsi |
| --- | --- |
| [backend/laravel](backend/laravel) | Web pengemudi dan operator, API, migrasi dan seeder |
| [algorithm/parking_planner](algorithm/parking_planner) | API FastAPI dan perhitungan slot serta rute |
| [algorithm/worker](algorithm/worker) | Subscriber MQTT yang meneruskan observasi ke Laravel |
| [algorithm/prototypes/single_floor](algorithm/prototypes/single_floor) | Prototipe satu lantai dan simulator referensi |
| [arduino](arduino) | Sketch uji satu ultrasonik |
| [docker](docker) | Image dan konfigurasi layanan |
| [docs](docs/README.md) | Indeks teknis, hardware, pengembangan dan deployment |

Firmware terintegrasi empat ESP32 dan pengujian perangkat fisik masih menjadi
pekerjaan lanjutan. Rancangan skematik menggunakan GPIO langsung untuk sensor
dan demultiplexer khusus LED. [Status hardware](docs/hardware/firmware-esp32.md)
