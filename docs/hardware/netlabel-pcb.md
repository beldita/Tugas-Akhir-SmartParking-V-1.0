# Net label skematik dan PCB

[Indeks dokumentasi](../README.md) · [Topologi fasilitas](../software/topologi.md)

Gunakan satu nama yang sama di kedua ujung sambungan dan periksa scope label antarsheet pada netlist. GPIO fisik ada di [port mapping](port-mapping.md).

| Rail | Penggunaan |
| --- | --- |
| VIN_12V | Adaptor ke distribusi input buck |
| A_5V | DevKit A/A-J dan 11 ultrasonik termasuk kedua palang |
| B_5V | DevKit B/B-J dan sembilan ultrasonik jalur |
| A_3V3 | Modul LDR 3,3 V dan decoder lantai 1 |
| B_3V3 | Modul LDR 3,3 V dan decoder lantai 2 |
| SERVO_5V | Suplai khusus kedua servo |
| GND | Referensi bersama, jalur balik arus servo ke distribusi |

A_LED_SEL0–2 dan B_LED_SEL0–2 menghubungkan GPIO13/14/16 ke A0/A1/A2 decoder masing-masing. A_LED_EN dan B_LED_EN menghubungkan GPIO17 ke G2. A_GATE_ENTRY_PWM dan A_GATE_EXIT_PWM berasal dari GPIO21 dan GPIO22 pada A.

## Ultrasonik

ECHO_5V berada di sisi konektor sebelum resistor seri 10 kΩ. ECHO_3V3 berada di sisi input ESP32 dan terhubung juga ke resistor 15 kΩ ke GND. Tegangan H nominal setelah pembagi sekitar 3,0 V.

| Sensor | Node | TRIG | ECHO sensor | ECHO GPIO |
| --- | --- | --- | --- | --- |
| US01 | A | US01_TRIG | US01_ECHO_5V | US01_ECHO_3V3 |
| US02 | A-J | US02_TRIG | US02_ECHO_5V | US02_ECHO_3V3 |
| US03 | A-J | US03_TRIG | US03_ECHO_5V | US03_ECHO_3V3 |
| US04 | A-J | US04_TRIG | US04_ECHO_5V | US04_ECHO_3V3 |
| US05 | A-J | US05_TRIG | US05_ECHO_5V | US05_ECHO_3V3 |
| US06 | A-J | US06_TRIG | US06_ECHO_5V | US06_ECHO_3V3 |
| US07 | A-J | US07_TRIG | US07_ECHO_5V | US07_ECHO_3V3 |
| US08 | A-J | US08_TRIG | US08_ECHO_5V | US08_ECHO_3V3 |
| US09 | A-J | US09_TRIG | US09_ECHO_5V | US09_ECHO_3V3 |
| US10 | A-J | US10_TRIG | US10_ECHO_5V | US10_ECHO_3V3 |
| US11 | A | US11_TRIG | US11_ECHO_5V | US11_ECHO_3V3 |
| US12 | B-J | US12_TRIG | US12_ECHO_5V | US12_ECHO_3V3 |
| US13 | B-J | US13_TRIG | US13_ECHO_5V | US13_ECHO_3V3 |
| US14 | B-J | US14_TRIG | US14_ECHO_5V | US14_ECHO_3V3 |
| US15 | B-J | US15_TRIG | US15_ECHO_5V | US15_ECHO_3V3 |
| US16 | B-J | US16_TRIG | US16_ECHO_5V | US16_ECHO_3V3 |
| US17 | B-J | US17_TRIG | US17_ECHO_5V | US17_ECHO_3V3 |
| US18 | B-J | US18_TRIG | US18_ECHO_5V | US18_ECHO_3V3 |
| US19 | B-J | US19_TRIG | US19_ECHO_5V | US19_ECHO_3V3 |
| US20 | B-J | US20_TRIG | US20_ECHO_5V | US20_ECHO_3V3 |

## LDR dan LED

Net DO pada tabel berada di domain input ESP32. Jika diperlukan pembagi untuk DO 5 V, beri akhiran _5V pada sisi modul. LED_DRV adalah sisi keluaran Y sebelum resistor. LED_A adalah sisi anoda setelah resistor.

| Slot | DO ke GPIO | Y ke resistor | Resistor ke anoda |
| --- | --- | --- | --- |
| L1-S01 | L1_LDR01_DO | L1_LED01_DRV | L1_LED01_A |
| L1-S02 | L1_LDR02_DO | L1_LED02_DRV | L1_LED02_A |
| L1-S03 | L1_LDR03_DO | L1_LED03_DRV | L1_LED03_A |
| L1-S04 | L1_LDR04_DO | L1_LED04_DRV | L1_LED04_A |
| L1-S05 | L1_LDR05_DO | L1_LED05_DRV | L1_LED05_A |
| L1-S06 | L1_LDR06_DO | L1_LED06_DRV | L1_LED06_A |
| L1-S07 | L1_LDR07_DO | L1_LED07_DRV | L1_LED07_A |
| L1-S08 | L1_LDR08_DO | L1_LED08_DRV | L1_LED08_A |
| L2-S01 | L2_LDR01_DO | L2_LED01_DRV | L2_LED01_A |
| L2-S02 | L2_LDR02_DO | L2_LED02_DRV | L2_LED02_A |
| L2-S03 | L2_LDR03_DO | L2_LED03_DRV | L2_LED03_A |
| L2-S04 | L2_LDR04_DO | L2_LED04_DRV | L2_LED04_A |
| L2-S05 | L2_LDR05_DO | L2_LED05_DRV | L2_LED05_A |
| L2-S06 | L2_LDR06_DO | L2_LED06_DRV | L2_LED06_A |
| L2-S07 | L2_LDR07_DO | L2_LED07_DRV | L2_LED07_A |
| L2-S08 | L2_LDR08_DO | L2_LED08_DRV | L2_LED08_A |

Periksa ERC dan netlist sebelum routing. Setiap sinyal TRIG, ECHO dan DO harus memiliki pasangan GPIO sesuai tabel, tanpa sambungan silang antar-kanal. Periksa konektor, GND, orientasi header dan pembagi ECHO. Terapkan [wiring](wiring-diagram.md) dan [rail daya](komponen-dan-daya.md).
