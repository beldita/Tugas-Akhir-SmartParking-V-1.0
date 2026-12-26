# Operasi dan pengujian IoT

[Indeks](../README.md) · [Topologi](topologi.md) · [Telemetri](integrasi.md)

## Perintah LED

~~~mermaid
sequenceDiagram
    actor O as Operator atau klien
    participant L as Laravel
    participant DB as PostgreSQL
    participant B as EMQX
    participant E as Perangkat target
    O->>L: POST perintah LED
    L->>DB: Simpan override atau hapus saat AUTO
    opt MQTT aktif
        L->>B: Publish kondisi LED slot
        B-->>E: Kirim ke pelanggan topik
    end
    opt HTTP push aktif dan URL terisi
        L->>E: Kirim kondisi LED
    end
    L-->>O: Status slot dan hasil pengiriman
~~~

Endpoint `POST /api/leds/slots/{code}/command` menerima perintah per slot. Topik `{prefix}/{site}/leds/{code}/command` membawa `slot_code`, `led_color`, `led_on`, `blink`, `mode`, `status` dan `updated_at`. Konfigurasi operator menentukan retain. Contoh body HTTP untuk mengembalikan kendali otomatis adalah `{"color":"AUTO"}`. Periksa hasil tiap transport secara terpisah. Konfirmasi nyala aktual memerlukan pengamatan atau umpan balik perangkat.

API mendukung GREEN, AMBER, RED, OFF dan AUTO. Rancangan LED satu warna hanya dapat menunjukkan nyala, padam atau kedipan. Tentukan prioritas antara override server dan kontrol lokal LDR serta masa berlaku perintah retained sebelum mengaktifkan kendali jarak jauh. Firmware penerima masih perlu diimplementasikan. [Controller LED](../../backend/laravel/app/Http/Controllers/Api/LedIndicatorController.php)

## Pengujian sebelum pemasangan

| Skenario | Cara memeriksa | Hasil yang diharapkan |
| --- | --- | --- |
| Sesi baru | Pilih gerbang, kirim MEASURED dengan waktu setelah sesi dibuka | Sesi keluar dari WAITING_FOR_MEASUREMENT dan worker memproses rute |
| Duplikat | Kirim ulang UUID dan payload identik | Satu baris event dan respons duplicate pada pengulangan |
| Urutan terbalik | Kirim status LDR lebih lama dari periode aktif | Event tersimpan untuk audit, status aktif tetap |
| Jalur terhalang | Kirim BLOCKED pada edge rute aktif lalu CLEAR | Periksa revisi terdampak dan sensor lain yang masih memblokir edge |
| Broker terputus | Putuskan koneksi node uji lalu pulihkan | Ukur jeda pemulihan dan cek status terbaru. Uji operasi lokal saat firmware tersedia |
| LED | Kirim OFF lalu AUTO pada slot uji | Cocokkan hasil MQTT atau push, status override dan indikator fisik |

Catat versi firmware, kode perangkat, kode sensor, waktu UTC, UUID event, ID sesi, nomor revisi, hasil yang diharapkan dan hasil aktual. Pisahkan bukti simulator dari hasil perangkat fisik.

## Diagnosis

1. Jalankan `make status` dan periksa `docker compose logs --tail=100 mqtt-subscriber queue-worker`.
2. Jika data berhenti sebelum API, periksa alamat broker, prefix, site, kode sensor dan hak akses topik. Jika API menolak data, cek token telemetri, waktu dan tipe sensor.
3. Jika sesi masih menunggu, cocokkan kode gerbang dan waktu pengukuran. Jika status PENDING bertahan, cek antrean database `parking` dan kesehatan FastAPI.
4. Jika LED tidak mengikuti perintah, periksa `mqtt_result`, `push_result`, konfigurasi retain, dukungan firmware dan prioritas kendali lokal.

## Kontrol akses yang perlu diverifikasi

Untuk instalasi di luar jaringan uji, gunakan koneksi terenkripsi, identitas unik per node, serta ACL publish dan subscribe per topik. Batasi akses endpoint simulasi, konfigurasi dan perintah LED di jaringan atau gateway. Periksa [rute API](../../backend/laravel/routes/api.php) dan autentikasi di controller sebelum membuka akses. Simpan kredensial di luar Git, lakukan rotasi saat perangkat berganti dan samarkan token pada log pengujian. Penerapan kontrol ini perlu diverifikasi pada deployment tujuan.
