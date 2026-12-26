# Topologi jaringan dan denah parkir

[Indeks](../README.md) · [Kontrak MQTT](integrasi.md) · [Pemetaan GPIO](../hardware/port-mapping.md)

## Jaringan deployment

~~~mermaid
flowchart TD
    Edge["Wi-Fi · ESP32 atau simulator"] -->|MQTT 1884 host| Broker["EMQX · 1883 internal"]
    User["Browser lokal"] -->|HTTP 8100| Web["Nginx"]
    Broker --> Sub["mqtt-subscriber"]
    Sub -->|HTTP| Web
    Web --> PHP["Laravel"]
    PHP <-->|SQL| DB[("PostgreSQL")]
    PHP <-->|Cache| Redis
    DB -->|Antrean parking| Worker["queue-worker"]
    Worker -->|POST /route-plans| Planner["FastAPI · 8001 internal"]
    Worker -->|Revisi| DB
    PHP -->|Perintah LED jika aktif| Broker
~~~

Port host bawaan mengikuti [Compose](../../docker-compose.yml). Dari ESP32 gunakan alamat LAN host. Dari container gunakan DNS layanan, misalnya `emqx:1883`. FastAPI tersedia di loopback host pada 8101, dashboard broker pada 18084. Nama site dan prefix MQTT mengikuti konfigurasi operator. Periksa [deployment](../deployment/README.md) untuk akses dari luar host.

## Graf fasilitas

Graf berikut mengikuti [RealTwoFloorGarageSeeder](../../backend/laravel/database/seeders/RealTwoFloorGarageSeeder.php). Setiap garis mewakili dua edge berlawanan arah. Angka menunjukkan meter. Posisi gambar menunjukkan keterhubungan, tanpa skala geometris. Jalur ke setiap slot sepanjang 1 m ditulis dalam tabel agar diagram tetap terbaca di ponsel.

### Lantai 1

~~~mermaid
flowchart TD
    ENTRY ---|5| N1
    N1 ---|5| N2
    N1 ---|7| N3
    N2 ---|6| N4
    N3 ---|8| N5
    N4 ---|8| N5
    N4 ---|7| N6
    N5 ---|8| N7
    N6 ---|8| N7
    N1 ---|10| R1["L1-RAMP-UP"]
    R1 ---|12| R2["L2-RAMP-UP"]
~~~

### Lantai 2

~~~mermaid
flowchart TD
    R2["L2-RAMP-UP"] ---|10| N8
    N8 ---|7| N9
    N8 ---|5| N10
    N9 ---|6| N11
    N10 ---|6| N12
    N11 ---|8| N12
    N11 ---|7| N13
    N12 ---|6| N14
    N13 ---|8| N14
~~~

| Lantai | Simpang dan slot yang terhubung | Kode sensor okupansi |
| --- | --- | --- |
| 1 | N4 → A, N5 → B/C/D, N2 → E, N3 → F/G/H | LDR-A hingga LDR-H |
| 2 | N11 → I/J/K, N12 → L, N9 → M/N/O, N10 → P | LDR-I hingga LDR-P |

## Rekonsiliasi perangkat

| Fungsi | Rancangan fisik | Registrasi seeder fasilitas |
| --- | ---: | --- |
| Okupansi | 16 modul LDR | 16 kode LDR berdasarkan huruf slot |
| Palang | 2 ultrasonik | Hanya US-ENTRY untuk panjang kendaraan |
| Jalur dan ramp | 18 ultrasonik | US-N1 hingga US-N14 dan US-RAMP-L1-L2 |

Dari 20 ultrasonik fisik, seeder mencakup 16 identitas. Tetapkan fungsi dan kode untuk palang keluar dan tiga titik jalur tambahan sebelum mengaktifkan seluruh node. Cocokkan juga posisi sensor ramp dan urutan kabel dengan denah aktual. Satu hasil jarak ultrasonik memerlukan metode pengukuran dan kalibrasi tersendiri untuk menghasilkan panjang kendaraan.

Gunakan seeder fasilitas pada database khusus uji. Proses ini menghapus histori domain. Seeder demo memakai kode lain, termasuk `US-L1-ENTRY`. Periksa topologi yang aktif sebelum mengirim data.
