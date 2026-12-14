# Memori agent Smart Parking

[Peta sistem dan status](PROJECT.md) memuat konteks bersama. Pilih memo berdasarkan bagian yang dikerjakan.

[Panduan pengembangan](../development/README.md) memuat perintah lokal dan cara menyiapkan perubahan. Gunakan [backlog eksekusi](../development/BACKLOG.md) untuk melihat dependensi antarperan.

| Peran | Cakupan |
| --- | --- |
| [Backend dan data](roles/backend-data.md) | Laravel, API, PostgreSQL, sesi, revisi rute |
| [Algoritma dan topologi](roles/routing.md) | FastAPI, A*, Dijkstra, graf dan migrasi peta |
| [IoT dan realtime](roles/iot-realtime.md) | Sensor, simulator, EMQX, MQTT, Reverb |
| [Frontend](roles/frontend.md) | Blade, Tailwind, halaman pengemudi dan operator |
| [Copilot operator](roles/copilot.md) | Ringkasan operasional dan batas akses |
| [DevOps dan QA](roles/devops-qa.md) | Compose, startup lokal, pengujian lintas layanan |

Gunakan kode, migrasi, dan tes checkout aktif untuk memeriksa perilaku. Simpan keputusan lintas peran dan status komponen di [peta sistem](PROJECT.md). Simpan detail implementasi dan catatan yang relevan untuk satu komponen di memo perannya. Gunakan [log](LOG.md) sebagai riwayat pemeriksaan dan perubahan penting.

Saat serah terima, jelaskan perubahan, kontrak atau komponen yang terdampak, langkah verifikasi beserta hasilnya, dan bagian yang masih tertunda. Jika kontrak bersama berubah, perbarui memo pemilik kontrak dan tautkan dari memo pemakainya.
