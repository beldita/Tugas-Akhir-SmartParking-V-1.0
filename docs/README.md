# Dokumentasi teknis Smart Parking

Dokumentasi ini mengikuti checkout proyek di `Downloads/Tugas-Akhir-SmartParking-V-1.0`. Bagian software menggambarkan kode di working tree, termasuk perubahan lokal yang sudah ada. Bagian hardware menggambarkan rancangan dua lantai yang akan dibangun.

## Hardware

| Dokumen | Isi |
| --- | --- |
| [Arsitektur dan flowchart hardware](hardware/arsitektur-dan-flowchart.md) | Distribusi perangkat per lantai, blok sinyal dan daya, alur firmware, dan uji prototipe. |
| [Port mapping dan wiring](hardware/port-mapping.md) | Pemetaan GPIO per sensor, LED dan servo untuk empat node referensi, serta batas pin DevKit. |
| [Tabel net label PCB](hardware/netlabel-pcb.md) | Nama net untuk daya, kontrol, ultrasonik, LDR, LED, dan servo. |
| [Wiring diagram per komponen](hardware/wiring-diagram.md) | Sambungan GPIO langsung, pembagi ECHO, demultiplexer LED, servo dan suplai. |
| [Firmware ESP32](hardware/firmware-esp32.md) | Status sketch lama dan target migrasi empat profil GPIO langsung. |
| [Daftar komponen dan daya](hardware/komponen-dan-daya.md) | BOM per lantai, distribusi LM2596, anggaran arus dan contoh rating adaptor. |

## Software

| Dokumen | Isi |
| --- | --- |
| [Arsitektur dan alur aplikasi](software/arsitektur.md) | Komponen, tanggung jawab layanan, alur pengemudi, A*, Dijkstra, reroute, dan broadcast. |
| [Topologi area parkir](software/topologi.md) | Graf hasil seeder, bobot dan arah edge, slot demo, serta pemetaan ke target hardware. |
| [Integrasi MQTT dan API](software/mqtt-dan-api.md) | Host dan topik MQTT, payload sesuai kode, flowchart ingest, kontrak API, dan batas integrasi. |
| [Basis data, ERD, dan DDL](software/basis-data.md) | Relasi fisik dan logis, kamus data inti, indeks serta DDL ekuivalen PostgreSQL. |
| [Operasional dan pengujian](software/operasional-dan-pengujian.md) | Profil Compose, verifikasi aplikasi, uji integrasi 16 slot, dan diagnosis kegagalan. |
| [Runbook repo](RUNBOOK.md) | Panduan operasional yang sudah tersedia. |

## Kondisi sistem saat dokumen dibuat

| Area | Kondisi |
| --- | --- |
| Hardware | Rancangan referensi empat ESP32 untuk 16 slot dan 20 ultrasonik. TRIG, ECHO dan DO masuk melalui GPIO khusus. Decoder hanya untuk LED. Setiap node memiliki koneksi MQTT sendiri. Firmware GPIO langsung belum diimplementasikan. |
| Topologi software | Seeder menyediakan dua lantai, empat slot demo, dan sembilan node. Denah fisik dan pemetaan 16 slot masih perlu dikonfirmasi. |
| Telemetri | Consumer MQTT Laravel meneruskan JSON ke endpoint telemetri. Event LDR dapat diproses sebagai periode sensor, sementara pembaruan status slot dari LDR belum diimplementasikan. |
| Sesi pengemudi | UI/API menerima jenis, panjang, dan lebar kendaraan dari input pengguna. Integrasi pengukuran panjang dari ultrasonik palang belum tersedia pada kontrak ingest ini. |

Mulai dari port mapping untuk pekerjaan skematik dan dari arsitektur software untuk pekerjaan aplikasi. Gunakan dokumen MQTT saat kedua jalur siap dihubungkan. Diagram ditulis dengan Mermaid.
