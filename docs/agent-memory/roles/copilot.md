# Copilot operator

- [OperationalMemoryController](../../../backend/laravel/app/Http/Controllers/Api/OperationalMemoryController.php) menyediakan `GET /api/copilot/operational-summary` di balik middleware `auth`.
- Respons mencakup `generated_at`, `active_sensor_states`, `recent_route_revisions` dan `notice`. Riwayat berasal dari maksimal 20 revisi terbaru dengan `reason` terisi.
- Batasi copilot pada pembacaan ringkasan. Pertahankan sesi pengemudi anonim dan tampilkan umur observasi saat menjelaskan kondisi sensor. Ikuti [desain copilot awal](<../../../algorithm/prototypes/single_floor/docs/COPILOT_SCOPE.md>).
- Verifikasi akses operator setelah alur login tersedia. Saat menghubungkan UI, uji respons ketika periode sensor belum ada atau riwayat reroute kosong.
