# Smart Parking Algorithm Service

Folder ini adalah batas integrasi antara aplikasi Laravel dan algoritma routing.

```text
algorithm/
├── app/                         # Service FastAPI produksi (stateless)
├── tests/                       # Tes deterministik untuk service produksi
├── reference/
│   └── astar-dijkstra-prototype/ # Prototipe asli, tidak dipanggil Laravel
├── requirements.txt              # Dependensi runtime service
├── requirements-dev.txt          # Alat lint/format/CI
└── Makefile
```

## Kontrak Laravel

Laravel adalah pemilik data operasional: revisi topologi, status sensor, slot, dan riwayat rute. Laravel mengirim snapshot ke `POST /route-plans`; FastAPI tidak membaca database maupun file JSON bersama. Respons memuat slot terpilih, rute Dijkstra, kandidat A*, dan `topology_revision` yang sama dengan request.

Endpoint: `GET /health`, `POST /route-plans`, dan `GET /docs` saat service berjalan.

## Perintah lokal

```sh
cd algorithm
make install-dev
make check
make run
```

Service berjalan pada `http://localhost:8001`. Docker Compose dari akar proyek membangunnya dengan `docker compose build algorithm` dan menjalankannya sebagai `app.main:app`.

## Prototipe referensi

`reference/astar-dijkstra-prototype` mempertahankan implementasi asli A*, Dijkstra, simulator, dashboard, dan data satu lantai. Ia sengaja tidak masuk jalur deploy atau CI produksi. Jalankan hanya untuk riset/manual verification setelah mengatur `SMART_PARKING_DATABASE_URL`.

Saat peta fisik dua lantai sudah final, ubah snapshot yang Laravel kirimkan—bukan menyalin JSON satu-lantai dari prototipe ke service produksi.
