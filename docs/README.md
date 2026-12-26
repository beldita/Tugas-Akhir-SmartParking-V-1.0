# Dokumentasi Smart Parking

Mulai dari [README proyek](../README.md) untuk menyiapkan demo atau pilih bagian
sesuai pekerjaan Anda. Diagram Mermaid dapat dibaca langsung di GitHub.

## Software

| Dokumen | Cakupan |
| --- | --- |
| [Use case dan flowchart](software/alur-pengguna.md) | Aktor, batas sistem, navigasi pengemudi, reroute dan arsitektur layanan |
| [Integrasi MQTT dan API](software/integrasi.md) | Topik, status sensor, API sesi, alur data, [call flow MQTT](software/integrasi.md#call-flow-mqtt), dan uji integrasi |
| [Topologi](software/topologi.md) | Jaringan, graf dua lantai dan kecocokan sensor dengan seeder |
| [Operasi IoT](software/operasi-iot.md) | Call flow perintah LED, uji penerimaan, kontrol akses dan diagnosis |
| [Basis data](software/basis-data.md) | ERD, relasi FK, kamus data, constraint dan sumber DDL |

## Hardware

| Dokumen | Cakupan |
| --- | --- |
| [Arsitektur dan flowchart](hardware/arsitektur-dan-flowchart.md) | Pembagian perangkat, komunikasi dan siklus baca sensor |
| [Port mapping](hardware/port-mapping.md) | Rancangan empat DevKit, GPIO per sensor, servo dan tabel kebenaran LED |
| [Wiring](hardware/wiring-diagram.md) | Koneksi listrik setiap perangkat dan pembagi ECHO |
| [Net label PCB](hardware/netlabel-pcb.md) | Nama sinyal dan rail untuk skematik |
| [Daftar komponen dan daya](hardware/komponen-dan-daya.md) | BOM, distribusi LM2596 dan perhitungan arus |
| [Firmware](hardware/firmware-esp32.md) | Sketch uji yang tersedia dan target firmware GPIO langsung |

## Pengembangan dan operasi

- [Panduan pengembangan](development/README.md) untuk setup, pengujian, dan struktur kode.
- [Deployment](deployment/README.md) untuk Windows, Linux, backup dan Pangolin.
- [Backlog implementasi](development/BACKLOG.md) dan [rencana induk](development/SMART_PARKING_MASTER_PLAN.md) untuk riwayat pekerjaan.
- [Catatan teknis](agent-memory/README.md) untuk handoff pengembangan.

Dokumen software mengikuti implementasi branch utama. Dokumen hardware adalah
rancangan referensi untuk 16 slot, 20 ultrasonik dan dua servo. Pemetaan sensor
fisik ke identitas backend dan pengujian firmware terintegrasi masih diperlukan.
