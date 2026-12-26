# Port mapping Smart Parking

[Indeks dokumentasi](../README.md) · [Topologi fasilitas](../software/topologi.md)

Targetnya 20 ultrasonik dengan TRIG dan ECHO terpisah, 16 modul LDR dengan DO ke GPIO, dua servo pada satu pengendali, dan dua CD74HC238 untuk 16 LED. Semua node berkomunikasi dengan broker MQTT melalui Wi-Fi.

Dengan pembagian dua papan semula, A memerlukan 36 GPIO (22 ultrasonik + 8 LDR + 2 servo + 4 LED), dan B 30 GPIO (18 + 8 + 4). DevKitC V4 WROOM menyediakan 26 GPIO header setelah pin flash dikeluarkan, termasuk pin dengan batasan. Empat DevKit di bawah adalah desain referensi untuk mempertahankan koneksi sensor langsung. Validasi pinout Type-C, GPIO16/17 dan dimensi header sebelum membuat carrier atau membeli papan. Jika jumlah papan harus tetap dua, pemetaan perlu dihitung ulang untuk pengendali yang memiliki cukup GPIO. [Header DevKitC V4](https://docs.espressif.com/projects/esp-dev-kits/en/latest/esp32/esp32-devkitc/user_guide.html)

| Node | Fungsi | GPIO terpakai | Cadangan pada daftar pin yang dipakai sebagai acuan |
| --- | --- | ---: | --- |
| A | LDR dan LED lantai 1, US01 dan US11, dua servo | 18 | GPIO23 |
| A-J | Ultrasonik jalur lantai 1 | 18 | GPIO4 |
| B | LDR dan LED lantai 2 | 12 | GPIO4, 18, 19, 21, 22, 23, 27 |
| B-J | Ultrasonik jalur lantai 2 | 18 | GPIO4 |

Nomor di tabel adalah GPIO. GPIO34/35/36/39 hanya input dan memerlukan bias eksternal jika sinyal bisa mengambang. GPIO0/2/5/12/15, UART0 GPIO1/3, dan flash GPIO6–11 dikeluarkan dari pemetaan. GPIO16/17 diasumsikan bebas pada papan WROOM yang dipilih. Verifikasi errata GPIO36/39 bila memakai interrupt dan mode sleep. [Panduan GPIO ESP32](https://docs.espressif.com/projects/esp-idf/en/latest/esp32/api-reference/peripherals/gpio.html)

## Ultrasonik

| Sensor | Lokasi | Node | GPIO TRIG | GPIO ECHO melalui pembagi |
| --- | --- | --- | ---: | ---: |
| US01 | Palang masuk | A | 18 | 27 |
| US02 | Lantai 1 · Jalur 01 | A-J | 13 | 25 |
| US03 | Lantai 1 · Jalur 02 | A-J | 14 | 26 |
| US04 | Lantai 1 · Jalur 03 | A-J | 16 | 27 |
| US05 | Lantai 1 · Jalur 04 | A-J | 17 | 32 |
| US06 | Lantai 1 · Jalur 05 | A-J | 18 | 33 |
| US07 | Lantai 1 · Jalur 06 | A-J | 19 | 34 |
| US08 | Lantai 1 · Jalur 07 | A-J | 21 | 35 |
| US09 | Lantai 1 · Jalur 08 | A-J | 22 | 36 |
| US10 | Lantai 1 · Jalur 09 | A-J | 23 | 39 |
| US11 | Palang keluar | A | 19 | 4 |
| US12 | Lantai 2 · Jalur 01 | B-J | 13 | 25 |
| US13 | Lantai 2 · Jalur 02 | B-J | 14 | 26 |
| US14 | Lantai 2 · Jalur 03 | B-J | 16 | 27 |
| US15 | Lantai 2 · Jalur 04 | B-J | 17 | 32 |
| US16 | Lantai 2 · Jalur 05 | B-J | 18 | 33 |
| US17 | Lantai 2 · Jalur 06 | B-J | 19 | 34 |
| US18 | Lantai 2 · Jalur 07 | B-J | 21 | 35 |
| US19 | Lantai 2 · Jalur 08 | B-J | 22 | 36 |
| US20 | Lantai 2 · Jalur 09 | B-J | 23 | 39 |

## Slot dan decoder

| Slot | Node | GPIO DO | Keluaran LED |
| --- | --- | ---: | --- |
| L1-S01 | A | 32 | Y0 |
| L1-S02 | A | 33 | Y1 |
| L1-S03 | A | 34 | Y2 |
| L1-S04 | A | 35 | Y3 |
| L1-S05 | A | 36 | Y4 |
| L1-S06 | A | 39 | Y5 |
| L1-S07 | A | 25 | Y6 |
| L1-S08 | A | 26 | Y7 |
| L2-S01 | B | 32 | Y0 |
| L2-S02 | B | 33 | Y1 |
| L2-S03 | B | 34 | Y2 |
| L2-S04 | B | 35 | Y3 |
| L2-S05 | B | 36 | Y4 |
| L2-S06 | B | 39 | Y5 |
| L2-S07 | B | 25 | Y6 |
| L2-S08 | B | 26 | Y7 |

Pada A dan B, GPIO13 → A0, GPIO14 → A1, GPIO16 → A2 dan GPIO17 → G2 decoder. Ikat G0/G1 aktif rendah ke GND. Beri pull-down G2 agar LED padam saat reset. Servo masuk memakai GPIO21 A dan servo keluar GPIO22 A. Kedua servo mendapat cabang daya 5 V khusus dan GND bersama.

## Tabel kebenaran LED

Saat G2 rendah, semua Y rendah. Dengan G2 tinggi dan kedua enable aktif rendah di GND, alamat 000 sampai 111 masing-masing mengaktifkan Y0 sampai Y7. Firmware menahan G2 rendah saat mengubah alamat dan mengaktifkannya hanya untuk slot yang terisi. Satu frame membawa bitmap delapan slot per lantai. Dua lantai mendukung 256 × 256 = 65.536 pola terlihat melalui penyegaran. Maksimum dua LED menerima arus pada satu saat, satu per lantai. Target awal 1 ms per slot, sekitar 125 Hz sebelum overhead dan maksimum 12,5% duty cycle per LED. Kecerahan fisik perlu diukur. [Tabel fungsi CD74HC238](https://www.ti.com/lit/ds/symlink/cd74hc238.pdf)

Lihat [wiring](wiring-diagram.md), [daftar komponen](komponen-dan-daya.md) dan [net label](netlabel-pcb.md). Pemetaan ini belum diuji pada board fisik.
