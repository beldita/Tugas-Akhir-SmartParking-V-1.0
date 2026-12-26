# Wiring diagram per komponen

[Indeks dokumentasi](../README.md) · [Topologi fasilitas](../software/topologi.md)

Gunakan [peta GPIO referensi](port-mapping.md). Cocokkan nomor dan orientasi pin konektor pada modul fisik. GND pengendali, sensor, logika dan servo memakai referensi bersama.

~~~mermaid
flowchart TD
    M["ESP32 lokal"] -->|GPIO TRIG| U["HC-SR04 5 V"]
    U -->|ECHO| R["10 kΩ seri dan 15 kΩ ke GND"] -->|GPIO input| M
    L["Modul LDR"] -->|DO kompatibel 3,3 V| M
    M -->|A0 A1 A2 G2| D["CD74HC238 3,3 V"] -->|Y0–Y7| I["Resistor seri per LED"]
    M -->|PWM pada node A| S["Servo masuk dan keluar · 5 V khusus"]
~~~

| Perangkat | Sambungan |
| --- | --- |
| ESP32 WROOM DevKit | Suplai lewat pin daya yang telah diverifikasi untuk board fisik. Periksa konfigurasi sebelum menghubungkan USB bersamaan. Bagi rail elektronik per lantai. |
| HC-SR04 | VCC ke 5 V sensor, GND ke GND lokal. Sambungkan TRIG ke GPIO keluaran khusus dan gunakan pull-down, misalnya 47 kΩ, agar tetap rendah saat boot. Verifikasi modul menerima trigger 3,3 V dengan pulsa minimal 10 µs. |
| ECHO | ECHO → 10 kΩ → GPIO input. Hubungkan GPIO yang sama ke GND lewat 15 kΩ. Nominal 5 V menjadi 3,0 V. Satu pembagi untuk setiap sensor. |
| Modul LDR | VCC sesuai spesifikasi, GND bersama dan DO ke GPIO setelah level HIGH diverifikasi. Pilih modul yang mendukung suplai 3,3 V. Bila perlu suplai 5 V, pastikan DO kompatibel lewat pembagi pasif yang sesuai atau pull-up 3,3 V pada keluaran open-collector tanpa pull-up bawaan ke 5 V. AO dibiarkan terbuka jika tersedia. |
| CD74HC238 | VCC 3,3 V, GND lokal, bypass 100 nF dekat IC. A0–A2 dan G2 ke GPIO. Dua enable aktif rendah ke GND. Beri pull-down pada G2. |
| LED | Y0–Y7 masing-masing menuju resistor seri dan anoda, katoda ke GND. Pilih arus berdasarkan kemampuan keluaran decoder pada 3,3 V, tegangan maju LED, dan arus kontinu bila scan berhenti. |
| Servo | PWM node A ke input servo. Verifikasi level PWM 3,3 V diterima. VCC ke buck servo 5 V, arahkan jalur balik arus ke distribusi daya. |

Untuk board yang membawa modul antena PCB, ikuti area bebas tembaga dan komponen sesuai datasheet modul. Periksa rail dan level logika dengan satu sensor terlebih dahulu. Lihat [anggaran daya](komponen-dan-daya.md). [Datasheet HC-SR04](https://cdn.sparkfun.com/datasheets/Sensors/Proximity/HCSR04.pdf) · [Datasheet CD74HC238](https://www.ti.com/lit/ds/symlink/cd74hc238.pdf)
