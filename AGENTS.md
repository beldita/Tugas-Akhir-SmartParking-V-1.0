# Panduan agent Smart Parking

Mulai dari [indeks memori proyek](docs/agent-memory/README.md), lalu baca [peta sistem dan status](docs/agent-memory/PROJECT.md) serta memo peran yang sesuai. Untuk pekerjaan lintas komponen, baca memo setiap komponen yang terdampak. Peran di indeks adalah panduan untuk agent yang mengerjakan tugas tersebut.

Gunakan [panduan pengembangan](docs/development/README.md) untuk startup dan verifikasi. [Backlog eksekusi](docs/development/BACKLOG.md) memuat entry point, dependensi, dan kriteria selesai pekerjaan MVP. Dari root, jalankan `make` untuk melihat perintah dan `make check` untuk baseline routing dan Compose.

Periksa implementasi dan tes di checkout aktif sebelum memakai catatan lama. Pertahankan prototipe di `algorithm/prototypes/single_floor/` saat mengembangkan integrasi. Jaga pembagian A* untuk pemilihan slot dan Dijkstra untuk rute, sesi pengemudi anonim, dan akses baca saja untuk copilot operator.

Saat merapikan repo, periksa rute, import, target Make, konfigurasi Docker, dan pemanggil sebelum memindahkan file. Gunakan `tidak_terpakai_sementara/` untuk artefak yang terbukti tidak digunakan dan catat asal serta alasan pemindahannya.

Setelah pekerjaan yang mengubah kontrak, perilaku, atau status verifikasi, perbarui memo terkait dan tambahkan ringkasan bukti ke [log](docs/agent-memory/LOG.md). Catat batas pengujian dan pekerjaan yang masih tertunda. Simpan nama variabel konfigurasi tanpa menyalin nilainya dari lingkungan lokal.
