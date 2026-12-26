# Smart Parking IoT

Smart Parking membantu pengemudi menemukan slot yang sesuai dengan ukuran kendaraan di gedung dua lantai. Saat slot terisi atau jalur terhalang, sistem dapat menghitung ulang rute dari posisi terakhir. Operator bisa memantau sensor dan mengelola denah melalui web.

[Mulai demo](#mulai-demo) · [Cara kerja](#cara-kerja) · [Perangkat](#perangkat) · [Dokumentasi lengkap](docs/README.md)

## Mulai demo

Untuk mencoba aplikasi tanpa perangkat fisik, gunakan **preview rute**. Untuk menguji perubahan rute secara langsung, gunakan **sesi navigasi** dan simulator MQTT.

### Instalasi lokal

Siapkan Git, Docker dengan Compose v2, GNU Make, Python 3, Node.js, npm dan curl. Di Windows, tersedia [panduan instalasi dengan Docker Desktop](docs/deployment/README.md).

Dari terminal, ambil proyek dan jalankan perintah berikut untuk instalasi baru dengan database kosong.

```sh
git clone https://github.com/beldita/Tugas-Akhir-SmartParking-V-1.0.git
cd Tugas-Akhir-SmartParking-V-1.0
make dev
make seed-demo
make smoke
```

`make dev` menyiapkan layanan, dependensi, migrasi dan aset web. `make seed-demo` mengisi denah contoh. `make smoke` memeriksa respons HTTP aplikasi dan planner.

### Coba aplikasi

1. Buka [preview rute](http://localhost:8100/preview), masukkan panjang kendaraan dan lihat rekomendasi slot serta urutan simpang.
2. Untuk mencoba sesi, buka [halaman pengemudi](http://localhost:8100/), pilih gerbang demo `L1-ENTRY` dan mulai sesi.
3. Setelah sesi menunggu pengukuran, kirim data dari `US-L1-ENTRY` menggunakan [contoh simulator MQTT](docs/agent-memory/roles/iot-realtime.md#uji-simulator-lokal). Periksa pembaruan rute dan konfirmasikan posisi di simpang.
4. Operator yang memiliki akun dapat masuk melalui [panel operator](http://localhost:8100/operator/login) untuk memeriksa kondisi fasilitas.

> **Perhatian saat mengganti denah.** `make seed-garage` dan `make deploy` menjalankan seeder fasilitas 16 slot yang menghapus histori domain. Gunakan database khusus inisialisasi. Untuk menjalankan kembali instalasi yang sudah ada, gunakan `make up`.

## Cara kerja

~~~mermaid
flowchart TD
    S["Sensor atau simulator"] -->|MQTT| B["EMQX"]
    B --> C["Subscriber Python"]
    C -->|HTTP| L["Laravel"]
    U["Pengemudi dan operator"] <-->|Web dan API| L
    L <--> DB[("PostgreSQL")]
    DB -->|Antrean parking| W["Worker navigasi"]
    W <-->|Permintaan dan hasil rute| F["FastAPI"]
    W -->|Revisi rute| DB
~~~

Laravel mengelola sesi, status sensor dan reservasi. Planner menggunakan A* untuk menilai biaya akses ke kandidat slot dan Dijkstra untuk menghitung jalur ke tujuan. Halaman pengemudi mengambil revisi terbaru secara berkala. [Diagram alur pengguna](docs/software/alur-pengguna.md) · [Call flow MQTT](docs/software/integrasi.md#call-flow-mqtt)

## Perangkat

| Bagian | Rancangan dua lantai | Status integrasi |
| --- | --- | --- |
| Slot | 16 LDR dan 16 LED | Seeder fasilitas memiliki 16 identitas LDR. LED satu warna memerlukan aturan untuk menerjemahkan perintah warna. |
| Ultrasonik | 18 titik jalur dan 2 palang | Seeder fasilitas memiliki 16 identitas ultrasonik. Tiga titik jalur dan palang keluar masih perlu dipetakan. |
| Pengendali | Empat ESP32 sebagai acuan, dua servo 5 V pada node A | Sketch yang tersedia menguji satu ultrasonik. Firmware terintegrasi dan pengujian fisik masih perlu diselesaikan. |

TRIG, ECHO dan DO LDR memakai GPIO khusus. Setiap ECHO 5 V melewati pembagi tegangan. Dua CD74HC238 memilih LED per lantai. [Port mapping](docs/hardware/port-mapping.md) · [Wiring](docs/hardware/wiring-diagram.md) · [Komponen dan daya](docs/hardware/komponen-dan-daya.md)

## Operasi lokal

| Kebutuhan | Perintah atau alamat bawaan |
| --- | --- |
| Periksa layanan dan log | `make status` dan `make logs` |
| Uji routing dan konfigurasi Compose | `make check` |
| Uji Laravel | `make test-laravel` |
| Cek FastAPI | [localhost:8101/health](http://localhost:8101/health) |
| Hubungkan MQTT dari host | TCP `1884` dan [dashboard EMQX](http://localhost:18084/) |
| Hentikan layanan dan pertahankan volume | `docker compose down` |

Jika sesi tertahan di `WAITING_FOR_MEASUREMENT`, cocokkan gerbang dan waktu pengukuran. Jika status `PENDING` bertahan, periksa `queue-worker` dan FastAPI. [Panduan diagnosis](docs/software/operasi-iot.md#diagnosis)

## Panduan teknis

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
