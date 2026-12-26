# Topologi parkir dan pemetaan lapangan

Sumber demo yang dipakai checkout ini adalah [SmartParkingTopologySeeder](../../backend/laravel/database/seeders/SmartParkingTopologySeeder.php). Revisi `demo-two-floor-v1` berisi **2 lantai, 9 node, 8 hubungan fisik atau 16 edge berarah, serta 4 slot**. Setiap hubungan dimasukkan dua kali dengan jarak sama. Edge arah balik memakai suffix `-REV`.

## Graf demo

~~~mermaid
flowchart LR
    subgraph L1["Lantai 1"]
        E["L1-ENTRY"]
        J1["L1-J1"]
        R1["L1-RAMP"]
        A1["L1-A1 · slot dan anchor"]
        A2["L1-A2 · slot dan anchor"]
        E <-->|"2 m"| J1
        J1 <-->|"2 m"| R1
        J1 <-->|"1 m"| A1
        J1 <-->|"1 m"| A2
    end
    subgraph L2["Lantai 2"]
        R2["L2-RAMP"]
        J2["L2-J1"]
        B1["L2-B1 · slot dan anchor"]
        B2["L2-B2 · slot dan anchor"]
        R2 <-->|"2 m"| J2
        J2 <-->|"1 m"| B1
        J2 <-->|"2 m"| B2
    end
    R1 <-->|"5 m"| R2
~~~

| Edge maju | Sumber | Tujuan | Jarak |
| --- | --- | --- | --- |
| ENTRY-J1 | L1-ENTRY | L1-J1 | 2 m |
| J1-RAMP | L1-J1 | L1-RAMP | 2 m |
| RAMP | L1-RAMP | L2-RAMP | 5 m |
| RAMP-J1 | L2-RAMP | L2-J1 | 2 m |
| J1-A1 | L1-J1 | L1-A1 | 1 m |
| J1-A2 | L1-J1 | L1-A2 | 1 m |
| L2-J1-B1 | L2-J1 | L2-B1 | 1 m |
| L2-J1-B2 | L2-J1 | L2-B2 | 2 m |

Slot demo berukuran 5,5 × 2,5 m, mendukung `CAR`, dan seeder menginisialisasinya sebagai `AVAILABLE`. Pada demo, kode slot sama dengan kode node anchor. Ketergantungan ini penting untuk reroute saat ini karena planner mengirim `selected_slot_code` sebagai `target_node_id` ke FastAPI. Jika keduanya berbeda pada denah fisik, ubah planner agar memakai `anchor_node_code` yang benar.

## Dari denah fisik ke graf software

| Elemen lapangan | Pemetaan software | Data yang masih diperlukan |
| --- | --- | --- |
| 8 slot di lantai 1 dan 8 di lantai 2 | Satu `parking_slots` per slot dan satu anchor rute yang bisa dijangkau | Denah, nama slot, ukuran, tipe kendaraan dan posisi anchor. |
| Simpang, pintu masuk, ramp | `parking_nodes` dengan lantai dan koordinat | Posisi, arah lalu lintas, dan titik transisi antarlantai. |
| Ruas jalan | Satu `parking_edges` untuk setiap arah yang diizinkan | Panjang aktual, arah, dan ID edge yang dikenai pembatasan. |
| 9 ultrasonik jalur per lantai | Label hardware → kode MQTT → node dan daftar ID edge terkait | Posisi sensor dan aturan penentuan `CLEAR/BLOCKED`. |
| 1 LDR per slot | Label hardware → kode sensor → slot target | Pemetaan kabel ke slot resmi serta perubahan ingest agar status LDR diterapkan ke slot. |
| Palang masuk dan keluar | Kontrol lokal ESP; integrasi sensor palang dicatat sebagai pengembangan | Lokasi, aturan operasi prototipe, dan apakah data palang diteruskan ke backend. |

Untuk hambatan dua arah, kirim kedua kode edge pada `blocked_edge_codes` apabila keduanya memang terhalang. Simulasi repo memblokir `J1-RAMP` pada satu arah. Pada checkout ini seeder tidak membuat isi `parking_sensors`. ID `OBS-L1-J1` dari simulator adalah contoh payload, bukan bukti registrasi sensor fisik.

Gunakan [port mapping hardware](../hardware/port-mapping.md) untuk label kabel. Rujukan [prototipe lama](../../algorithm/reference/astar-dijkstra-prototype/README.md) berguna untuk sejarah algoritma, sedangkan gambar dan tabel di atas mengikuti seeder Laravel.
