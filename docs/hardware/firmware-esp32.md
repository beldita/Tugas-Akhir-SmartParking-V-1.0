# Firmware ESP32 Smart Parking

[Indeks dokumentasi](../README.md) · [Topologi fasilitas](../software/topologi.md)

## Status implementasi

GitHub menyediakan [sketch uji satu ultrasonik](../../arduino/program_sensor_ultrasonik/program_sensor_ultrasonik.ino). Pin sketch uji berlaku untuk pemasangan satu sensor. Firmware terintegrasi untuk [empat DevKit](port-mapping.md) masih menjadi target implementasi. Verifikasi wiring tiap profil sebelum unggah.

| Profil referensi | Fungsi firmware |
| --- | --- |
| A | DO delapan LDR, scan decoder LED lantai 1, US01/US11 dan dua PWM servo |
| A-J | TRIG dan capture ECHO untuk US02–US10 |
| B | DO delapan LDR dan scan decoder LED lantai 2 |
| B-J | TRIG dan capture ECHO untuk US12–US20 |

## Alur program target

1. Set GPIO TRIG rendah dan G2 rendah pada boot. Konfigurasi GPIO input LDR dan ECHO serta PWM sesuai profil. GPIO input-only memerlukan bias eksternal bila keluarannya bisa mengambang.
2. Baca DO secara berkala, mulai dari 20 ms dan tiga sampel stabil. Atur polaritas per slot sesuai modul. Simpan status stabil dalam bitmap.
3. Saat scan LED, turunkan G2, ganti alamat A0–A2 dan naikkan G2 jika bit slot aktif. Tahan salinan bitmap satu frame. Uji kedipan dan kecerahan pada interval awal 1 ms per LED.
4. Kirim pulsa TRIG minimal 10 µs dari GPIO khusus lalu ukur ECHO pasangannya. Mulai dari jeda 60 ms dan timeout 30 ms. Gunakan capture nonblocking agar scan dan jaringan tetap berjalan. Verifikasi metode capture terhadap errata GPIO36/39 sebelum menyalakan interrupt dan sleep.
5. Jalankan Wi-Fi, NTP dan MQTT di jalur yang tidak menahan pembacaan lokal. Gunakan ID klien unik per node, sensor_code sesuai registrasi server dan timestamp UTC. Pertahankan UUID untuk pengiriman ulang observasi yang sama. [Kontrak MQTT dan API](../software/integrasi.md)
6. Tangani timeout sebagai data tidak diketahui dan buang observasi basi. Uji reconnect, identitas sensor, pemulihan suplai, dan operasi lokal ketika broker tidak tersedia.

[Diagram alur dan topologi](arsitektur-dan-flowchart.md) berlaku untuk target migrasi. Firmware target harus dibangun untuk keempat profil dan diuji terlebih dahulu dengan satu kanal per jenis, lalu semua node bersama. Untuk servo, kalibrasi posisi dan mekanisme di maket sebelum menjalankan aturan otomatis.
