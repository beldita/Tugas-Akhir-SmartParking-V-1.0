# SP-01 — Perapian folder algoritma

**Peran** Routing, DevOps dan QA · **Dependensi** SP-00 · [Rencana induk](../SMART_PARKING_MASTER_PLAN.md)

## Langkah kerja

- [x] Periksa path prototipe, Dockerfile Python, mount Compose, dan template `setup-smart-parking.bat`. Susun source aktif di `algorithm/parking_planner/`, tes di `algorithm/tests/`, serta rencanakan `algorithm/worker/` untuk SP-04.
- [x] Arahkan path snapshot dan proses prototipe ke direktori runtime. Pertahankan lima snapshot JSON, log, dan PID yang sebelumnya tersimpan. Lokasi aktif setelah penataan ulang adalah `algorithm/runtime/single_floor/`.
- [x] Masukkan `TMP/`, cache Python, `.venv/`, dan dependensi vendored prototipe ke aturan ignore serta kecualikan dari build. Keluarkan `.pyc` yang sudah tercatat dari pelacakan Git. Verifikasi pemasangan dependensi prototipe dari manifest.
- [x] Salin source FastAPI ke image, batasi bind mount pengembangan ke source yang dipakai, dan sesuaikan Compose serta template Windows. Jalankan image tanpa bind mount dan periksa `/health`.
- [x] Jalankan prototipe dengan database uji terpisah. Periksa lokasi keluaran setelah dijalankan ulang, lalu jalankan `make check` dan perbarui [memo routing](../../agent-memory/roles/routing.md).

## Kriteria selesai

`make check` lulus, image FastAPI berjalan tanpa bind mount, dan prototipe menulis keluaran ke direktori runtime.

## Bukti

Lihat [hasil SP-01](../../agent-memory/LOG.md#2026-12-13--sp-01-perapian-folder-algoritma). Template Windows diverifikasi melalui Dockerfile dan Compose yang dihasilkan dari isi template di Linux. Eksekusi skrip lengkap di Windows masih belum diuji.
