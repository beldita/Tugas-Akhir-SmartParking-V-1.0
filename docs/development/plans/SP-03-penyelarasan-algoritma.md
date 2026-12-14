# SP-03 — Penyelarasan algoritma

**Peran** Routing dan Backend/Data · **Dependensi** SP-01 · [Rencana induk](../SMART_PARKING_MASTER_PLAN.md)

## Langkah kerja

- [x] Rapikan nama paket aktif, folder prototipe, runtime, dan dokumentasi repo. Kelompokkan prototipe berdasar target Make dan perbarui Docker, skrip Windows, serta tautan.
- [x] Ekstrak rumus pemilihan slot dan inti Dijkstra prototipe ke paket planner. Pertahankan prioritas kelas, jarak Manhattan untuk skor, selisih dimensi, penalti reservasi, dan urutan saat seri. Hitung biaya akses A* dari graf yang dikirim Laravel. Gunakan heuristik pencarian nol jika skala gambar tidak cocok.
- [x] Pisahkan skema HTTP, orkestrasi planner, dan fungsi graf. Dukungan `target_slot_id` memungkinkan reroute ke slot yang sama. `destination_node_id` memungkinkan simpang akses dan titik slot ditetapkan terpisah. Pertahankan perilaku payload lama tanpa kelas slot.
- [x] Klasifikasikan panjang kendaraan di Laravel. Selaraskan data demo dua lantai, jalankan migrasi normal, dan tampilkan preview melalui halaman Laravel menggunakan FastAPI.
- [x] Uji kasus asli satu lantai untuk kelas kecil dan besar. Bandingkan slot, skor, urutan simpang, dan jarak. Jalankan tes kelas, heuristik, payload lama, target terblokir, serta submit form Laravel.

## Kriteria selesai

FastAPI dan prototipe memakai fungsi skor serta inti Dijkstra yang sama. Web menampilkan hasil aktual untuk denah demo. [Bukti verifikasi](../../agent-memory/LOG.md#2026-12-13--sp-03-penataan-repo-dan-integrasi-algoritma-prototipe)
