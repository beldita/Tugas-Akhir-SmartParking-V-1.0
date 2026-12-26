# Daftar komponen dan perhitungan daya

[Indeks dokumentasi](../README.md) · [Topologi fasilitas](../software/topologi.md)

Anggaran berikut berlaku untuk [rancangan referensi empat DevKit](port-mapping.md). TRIG, ECHO dan DO menggunakan GPIO khusus. CD74HC238 hanya dipakai untuk LED. Komponen dan rating akhir mengikuti pilihan board, modul sensor dan arus servo yang diukur.

| Komponen | Lantai 1 dan palang | Lantai 2 | Total |
| --- | ---: | ---: | ---: |
| ESP32 DevKit WROOM | 2 | 2 | 4 |
| Ultrasonik 5 V, TRIG kompatibel 3,3 V | 11 | 9 | 20 |
| Modul LDR digital, DO kompatibel 3,3 V | 8 | 8 | 16 |
| CD74HC238 pada 3,3 V | 1 | 1 | 2 |
| LED dan resistor seri | 8 pasang | 8 pasang | 16 pasang |
| Resistor pembagi ECHO 10 kΩ dan 15 kΩ | 11 pasang | 9 pasang | 20 pasang |
| Pull-down TRIG | 11 | 9 | 20 |
| Pull-down G2 dan bypass decoder 100 nF | 1 pasang | 1 pasang | 2 pasang |
| Servo 5 V | 2 | 0 | 2 |
| Buck elektronik 5 V dan buck logika 3,3 V | 1 set | 1 set | 2 set |
| Buck khusus servo 5 V | 1 | 0 | 1 |
| Adaptor 12 V DC | 1 bersama | — | 1 |

Pilih konektor, kabel, proteksi cabang dan kapasitor penyangga sesuai beban. Modul LDR sudah memiliki komparator bawaan. Verifikasi level DO, dan tambahkan bias atau pembagi pasif jika tipe modul membutuhkannya.

~~~mermaid
flowchart LR
    V["Adaptor 12 V"] --> A["Buck 5 V A"] --> AE["A dan A-J + 11 ultrasonik"]
    V --> B["Buck 5 V B"] --> BE["B dan B-J + 9 ultrasonik"]
    V --> C["Buck 3,3 V A"] --> AL["8 LDR dan decoder LED lantai 1"]
    V --> D["Buck 3,3 V B"] --> BL["8 LDR dan decoder LED lantai 2"]
    V --> S["Buck 5 V servo"] --> SV["Dua servo"]
~~~

Setel LM2596 dari input 12 V dengan voltmeter sebelum memasang perangkat. Konfirmasi tipe modul, kemampuan termal dan headroom input. Satukan GND dan arahkan arus balik servo langsung ke titik distribusi. Keluaran regulator 5 V dan 3,3 V didistribusikan melalui rail terpisah. [Datasheet LM2596](https://www.ti.com/lit/ds/symlink/lm2596.pdf)

| Rail dan asumsi | A dan A-J | B dan B-J |
| --- | ---: | ---: |
| 5 V DevKit, 2 × 500 mA alokasi | 1.000 mA | 1.000 mA |
| 5 V ultrasonik, 15 mA per sensor | 165 mA | 135 mA |
| **Subtotal 5 V** | **1.165 mA** | **1.135 mA** |
| 3,3 V LDR, 8 × 15 mA asumsi | 120 mA | 120 mA |
| 3,3 V decoder dan LED, alokasi | 25 mA | 25 mA |
| **Subtotal 3,3 V** | **145 mA** | **145 mA** |
| 5 V dengan margin 25% | 1,46 A | 1,42 A |
| 3,3 V dengan margin 25% | 0,182 A | 0,182 A |

Pilih buck 5 V yang teruji kontinu pada kebutuhan tiap lantai dan buck 3,3 V yang teruji minimal 0,25 A. Jika modul LDR perlu 5 V, pindahkan 120 mA per lantai ke subtotal 5 V lalu hitung ulang. Arus 15 mA HC-SR04 adalah angka nominal datasheet. [Datasheet HC-SR04](https://cdn.sparkfun.com/datasheets/Sensors/Proximity/HCSR04.pdf)

Contoh jika tiap servo memiliki stall 1 A pada 5 V, regulator servo perlu 2 A puncak atau 2,5 A dengan margin 25%. Beban elektronik 5 × (1,165 + 1,135) + 3,3 × (0,145 + 0,145) = 12,46 W. Dua servo menambah 10 W. Pada efisiensi asumsi 80%, input 12 V membutuhkan sekitar 2,34 A, atau 2,93 A dengan margin 25%. Adaptor 12 V 3 A nyaris mencapai anggaran contoh. Ukur arus servo aktual dan hitung ulang dari jumlah daya setiap rail dibagi efisiensi masing-masing regulator dan tegangan input minimum. Uji tegangan di konektor terjauh saat Wi-Fi aktif dan kedua servo bergerak.
