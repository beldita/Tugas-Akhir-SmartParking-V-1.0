# SP-04 — Sesi, MQTT, dan reroute

**Peran** Backend/Data, IoT, dan Routing · **Dependensi** SP-02 dan SP-03 · [Rencana induk](../SMART_PARKING_MASTER_PLAN.md)

## Langkah kerja

- [x] Buat API sesi anonim dengan bearer token, satu sesi menunggu per gerbang, konfirmasi simpang, dan pengakhiran sesi.
- [x] Tambahkan subscriber Compose di `algorithm/worker/` untuk meneruskan pesan QoS 1 dan token ingest ke Laravel.
- [x] Petakan LDR, ultrasonik gerbang, dan ultrasonik jalur. Catat duplikat, observasi terlambat, dan status blokir dari gabungan sensor aktif.
- [x] Proses antrean perencanaan setelah kondisi sensor tersimpan. Tahan slot secara atomik, pisahkan dari okupansi, dan lepaskan saat sesi selesai atau kedaluwarsa.
- [x] Simpan rute dan revisi dari simpang terkonfirmasi. Kembalikan data lantai serta transisi, dan pisahkan kegagalan FastAPI dari `NO_ROUTE`.

## Kriteria selesai

Di Compose, event simulator dari gerbang menghasilkan sesi dan rute yang bisa dibaca. Uji okupansi dan halangan yang berubah, event duplikat dan terlambat, dua sesi bersaing, token salah, serta FastAPI tidak tersedia. Tambahkan contoh pesan dan bukti ke [memo IoT](../../agent-memory/roles/iot-realtime.md) serta [log proyek](../../agent-memory/LOG.md).

## Serah terima

SP-05 menggunakan [kontrak API sesi](../../agent-memory/roles/backend-data.md). Jalankan
`make route-worker` untuk mengerjakan antrean dan gunakan [pesan simulator](../../agent-memory/roles/iot-realtime.md)
selama pengujian web. Halaman root masih menyediakan preview SP-03. Integrasi formulir dengan
sesi, polling revisi, dan gambar denah merupakan pekerjaan SP-05.
Lihat [hasil SP-04](../../agent-memory/LOG.md#2026-12-13--sp-04-sesi-mqtt-dan-reroute).
