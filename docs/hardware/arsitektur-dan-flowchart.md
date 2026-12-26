# Arsitektur dan flowchart hardware

[Indeks dokumentasi](../README.md) · [Topologi fasilitas](../software/topologi.md)

Rancangan referensi membagi tugas ke empat node independen. A mengelola slot lantai 1 dan kedua palang. A-J dan B-J masing-masing membaca sembilan ultrasonik jalur lantai 1 dan 2. B mengelola slot lantai 2. Setiap node memakai GPIO khusus untuk sensor serta ID MQTT unik. [Port mapping](port-mapping.md)

~~~mermaid
flowchart TD
    L1["8 LDR lantai 1"] --> A["A"]
    U1["US01 dan US11"] <-->|TRIG dan ECHO| A
    A --> S["2 servo"]
    A --> LA["Decoder dan 8 LED lantai 1"]
    J1["US02–US10"] <-->|TRIG dan ECHO| AJ["A-J"]
    L2["8 LDR lantai 2"] --> B["B"]
    B --> LB["Decoder dan 8 LED lantai 2"]
    J2["US12–US20"] <-->|TRIG dan ECHO| BJ["B-J"]
    A --> MQ["EMQX"]
    AJ --> MQ
    B --> MQ
    BJ --> MQ
    MQ --> SUB["Subscriber MQTT"] --> API["Laravel"]
    API --> DB[("PostgreSQL")]
    API --> ALG["FastAPI"]
    API --> UI["Web dan navigasi"]
    API --> REV["Reverb"] --> UI
~~~

~~~mermaid
flowchart TD
    BOOT["Konfigurasi GPIO, TRIG rendah dan decoder padam"] --> LOOP["Jadwal lokal dan antrean"]
    LOOP --> LDS["A/B membaca DO dan debounce tiap slot"]
    LDS --> LED["Perbarui bitmap dan scan LED"]
    LOOP --> US["A/A-J/B-J memicu satu sensor lokal"]
    US --> ECHO{"Pulsa ECHO valid?"}
    ECHO -->|Ya| TYPE{"Sensor palang?"}
    ECHO -->|Tidak| FAULT["Catat timeout atau status tidak diketahui"]
    TYPE -->|Ya| GATE["Proses aturan palang lokal setelah ditetapkan"]
    TYPE -->|Tidak| OBS["Evaluasi status jalur"]
    LDS --> MQTT["Antrekan observasi sesuai kontrak MQTT"]
    OBS --> MQTT
    MQTT --> NET["Task Wi-Fi dan MQTT dengan backoff"]
~~~

Mulai dengan jeda 60 ms antar-TRIG pada setiap node. Putaran merata awal sekitar 120 ms per palang di A dan 540 ms per titik di A-J/B-J, sebelum overhead. Empat node independen dapat memicu sensor pada waktu yang berdekatan. Uji pantulan silang, posisi pemasangan dan latensi dengan semua node aktif. Jika perlu, atur jadwal untuk area yang saling mengganggu. Uji saat broker terputus, ketika kedua servo bergerak dan ketika status sensor tidak diketahui. Kontrak data tetap mengikuti [MQTT dan API](../software/integrasi.md).

Aturan otomatis palang memerlukan uji di maket. Satu sensor per palang hanya mencakup bidang deteksinya. Timeout harus diuji sebagai kondisi tersendiri. Penggunaan pada kendaraan nyata memerlukan proteksi anti-jepit independen.

## Uji penerimaan perangkat

| Skenario | Hasil yang diperiksa |
| --- | --- |
| Slot dan indikator | Cocokkan perubahan DO dan LED untuk 16 slot. Ukur kedipan dan kecerahan saat seluruh LED dijadwalkan aktif. |
| Ultrasonik | Cocokkan TRIG dan ECHO tiap sensor. Uji timeout, pantulan silang dan latensi saat semua node berjalan. |
| Palang | Jalankan kedua servo pada maket dan ukur tegangan 5 V saat beban puncak. Uji perilaku ketika sensor tidak memberi data valid. |
| MQTT | Pastikan setiap node memakai client ID unik dan sensor_code terdaftar. Putus dan pulihkan broker untuk memeriksa loop lokal dan reconnect. |
| PCB | Cocokkan header fisik, level logika, netlist dan jalur balik daya sebelum fabrikasi. |
