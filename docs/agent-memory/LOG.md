# Log implementasi dan verifikasi

## 2026-12-30 · Panel Kontrol Parameter Algoritma A* & Dijkstra (`/operator/algorithm`)

- **Engine Python (`algorithm/parking_planner/`)**: menambahkan skema opsional `AlgorithmParams` di [schemas.py](../../algorithm/parking_planner/schemas.py) dan mendukung parameter dinamis pada [slot_selection.py](../../algorithm/parking_planner/slot_selection.py), [routing.py](../../algorithm/parking_planner/routing.py), dan [planner.py](../../algorithm/parking_planner/planner.py): metode heuristik slot (`manhattan`/`euclidean`/`zero`), bobot biaya akses (`w_g`), bobot heuristik (`w_h`), bobot penalti fit (`w_f`), `reservation_penalty`, mode heuristik graf A* (`auto`/`euclidean`/`zero`), serta `dijkstra_edge_multiplier`. Default mempertahankan perilaku sebelumnya 100%.
- **Panel Operator Laravel**: menambahkan [OperatorAlgorithmController.php](../../backend/laravel/app/Http/Controllers/OperatorAlgorithmController.php), rute `/operator/algorithm` di [routes/web.php](../../backend/laravel/routes/web.php), pengiriman `algorithm_params` ke FastAPI pada [ParkingRoutePlanner.php](../../backend/laravel/app/Services/ParkingRoutePlanner.php), halaman [algorithm.blade.php](../../backend/laravel/resources/views/operator/algorithm.blade.php) (3 tab: Parameter A* & Dijkstra, edit massal Bobot Jarak Antar Titik Dijkstra, dan edit massal Koordinat Heuristik Node A*), serta menu sidebar di [operator.blade.php](../../backend/laravel/resources/views/layouts/operator.blade.php) dan tombol pintasan di [dashboard.blade.php](../../backend/laravel/resources/views/operator/dashboard.blade.php).
- **Verifikasi**: 6/6 tes Python (`algorithm/tests`) lulus; `php -l` lulus untuk seluruh file PHP yang ditambah/diubah; `npm run build` (Vite) lulus (`1.63s`). PHPUnit penuh tidak dijalankan di host karena PHP lokal v8.3.6 (Composer memerlukan PHP >= 8.4.1 di container).

## 2026-12-27 · Batas Ambang Panjang (10 m) Inklusif ke Kelas `SMALL`

- Memperbarui [ParkingRoutePlanner.php](../../backend/laravel/app/Services/ParkingRoutePlanner.php) (`classifyLength`) agar nilai tepat pada ambang batas global (`vehicle_large_min_length_m`, default `10 m`) masuk ke kelas **`SMALL`** (`<= 10 m = SMALL`, `> 10 m` s.d. `20 m = LARGE`), sesuai panjang slot `SMALL` (`10 × 5 m`).
- Memperbarui label aturan di [settings.blade.php](../../backend/laravel/resources/views/operator/settings.blade.php), [route-preview.blade.php](../../backend/laravel/resources/views/parking/route-preview.blade.php), asersi tes di [OperatorDashboardTest.php](../../backend/laravel/tests/Feature/OperatorDashboardTest.php), dan catatan kontrak di [backend-data.md](roles/backend-data.md).
- Verifikasi: `php -l` lulus pada file PHP terkait dan `npm run build` lulus (`1.25s`). PHPUnit penuh tidak dijalankan di host karena PHP lokal v8.3.6 (Composer memerlukan PHP >= 8.4.1 di container).

## 2026-12-27 · Reset standar kendaraan dan slot

- Reset operator memperbarui klasifikasi kendaraan dan dimensi slot SMALL dan LARGE dalam satu transaksi, termasuk konversi slot MEDIUM lama ke SMALL. Batas 10 m eksklusif, maksimum 20 m inklusif, lebar 5 m. Cache geometri disegarkan setelah commit.
- Verifikasi awal di PHP 8.4 terisolasi lulus 21 tes Laravel (189 asersi). Lima tes algoritma dan validasi Compose lulus. Keterangan dan payload skenario web serta simulator MQTT diselaraskan dengan rentang kelas baru. Deployment aktif belum diuji.

## 2026-12-27 · Perbaikan Titik Biru Masuk Slot, Garis Halangan, 6 Skenario Uji & UI Produksi

- **Peta & pointer ([parking-map.js](../../backend/laravel/resources/js/parking-map.js))**:
  - Memperbaiki posisi titik biru kendaraan (`driver-marker-group`) dan garis rute akhir agar saat tiba di node jangkar atau slot tujuan, titik biru dan garis rute masuk tepat ke **tengah kotak slot parkir** (bukan berhenti di lorong / simpang `N`).
  - Menambahkan `blockedCorridorPath()` agar garis halangan merah-putih pada cabang koridor (`N1-N2`, `N1-N3`, `N8-N9`, `N8-N10`) hanya menandai ruas cabang yang terblokir tanpa menutupi koridor tengah yang sedang dilewati rute biru alternatif.
- **6 Skenario Uji Otomatis ([system-simulator.js](../../backend/laravel/resources/js/system-simulator.js))**:
  - Menambahkan helper `driveToSlot()` agar seluruh skenario (`far-slot`, `l2-obstacle`, `ramp-blocked`, `rush-hour`, `bool-esp32`, `congestion-recover`) melaju penuh mengikuti rute/reroute sampai titik biru masuk ke slot parkir tujuan.
  - Memperbaiki bug `stepForward()` agar tidak pernah mengirim `PASSING` ke sensor gerbang (`US-ENTRY` / `GATE_LENGTH`) dan menggunakan slot hasil alokasi aktual pada skenario `rush-hour`.
  - Menyinkronkan form kirim sensor manual di `/preview` dengan peta & HUD simulator melalui event `smart-parking:sim-updated`.
- **UI Web Produksi ([layouts/app.blade.php](../../backend/laravel/resources/views/layouts/app.blade.php), [navigate.blade.php](../../backend/laravel/resources/views/parking/navigate.blade.php), [driver-navigation.js](../../backend/laravel/resources/js/driver-navigation.js), [route-preview.blade.php](../../backend/laravel/resources/views/parking/route-preview.blade.php))**:
  - Menambahkan footer rapi pada halaman publik, gradasi hero yang lebih bersih, label kendaraan ramah pengguna (`Mobil Besar` / `Mobil Kecil`) dengan placeholder `Menunggu deteksi`, serta kartu skenario bernomor pada halaman `/preview`.
- **Operasional Server ([smart-parking.sh](../../smart-parking.sh))**:
  - `restart laravel` kini otomatis me-restart `nginx` bila `nginx` tidak disertakan, mencegah Nginx menyimpan IP container `laravel` lama (hang/504) di Podman/Docker.
- **Verifikasi**: `npm run build` (Vite v7.3.8, 66 modul) lulus dalam 2,83 dtk; `PYTHONPATH=algorithm python3 -m unittest discover -s algorithm/tests -v` lulus 5/5 tes; `bash -n smart-parking.sh` lulus. Tes PHPUnit lokal tidak dijalankan di host ini karena PHP lokal v8.3.6 (Composer memerlukan PHP >= 8.4.1 di dalam container).

## 2026-12-26 · Skrip Setup Linux (Docker & Podman) + Dukungan Reverse Proxy / Pangolin

- Menambahkan [setup-smart-parking.sh](../../setup-smart-parking.sh) dan [smart-parking.sh](../../smart-parking.sh) sebagai versi Linux dari skrip `.bat` dengan auto-deteksi Docker & Podman (rootless/rootful, SELinux Enforcing, `podman compose`/`podman-compose`, fallback tunggu layanan tanpa `--wait`, izin `644` pada `backend/laravel/.env`, izin tulis `storage`/`bootstrap/cache` untuk worker `php-fpm`, serta pelestarian `APP_URL` kustom saat re-run).
- Memperbarui [docker-compose.yml](../../docker-compose.yml), [.env.example](../../.env.example), dan Dockerfile layanan agar memakai nama image penuh `docker.io/...` dan `PARKING_WEB_BIND` (default `0.0.0.0`).
- Menambahkan `$middleware->trustProxies(at: '*')` di [backend/laravel/bootstrap/app.php](../../backend/laravel/bootstrap/app.php) agar Laravel mengenali HTTPS dari reverse proxy / Pangolin.
- Mendokumentasikan setup Linux (Docker & Podman) serta panduan tunneling Pangolin di [docs/deployment/README.md](../deployment/README.md) dan menautkannya dari [README.md](../../README.md).
- Verifikasi: `bash -n setup-smart-parking.sh`, `bash -n smart-parking.sh`, `make check` (5 tes routing Python + `docker compose config --quiet`), dan uji mock Podman + SELinux Enforcing. Pengujian penuh terhadap Podman dilakukan oleh pengguna di server Linux target (mengonfirmasi HTTP 200 setelah `chmod 644 backend/laravel/.env` dan `PARKING_WEB_BIND`).

## 2026-12-21 · Perbaikan Bug Simulasi Stuck `WAITING_FOR_MEASUREMENT` di Laptop Baru (`QUEUE_CONNECTION=redis` vs `database`)

- **Root cause**: [PlanDriverRoute.php](../../backend/laravel/app/Jobs/PlanDriverRoute.php) mengirim job rute secara eksplisit ke koneksi **`database`** (`$this->onConnection('database')->onQueue('parking')`), sedangkan [setup-smart-parking.bat](../../setup-smart-parking.bat) sebelumnya menyetel `QUEUE_CONNECTION=redis` dan [SystemCheckController.php](../../backend/laravel/app/Http/Controllers/Api/SystemCheckController.php), [ManualSensorSimulatorController.php](../../backend/laravel/app/Http/Controllers/Api/ManualSensorSimulatorController.php), serta `queue-worker` di [docker-compose.yml](../../docker-compose.yml) memanggil `queue:work` tanpa argumen koneksi `database`. Akibatnya job rute tertinggal di tabel PostgreSQL `jobs` dan sesi tetap `WAITING_FOR_MEASUREMENT`.
- **Perbaikan**: menambahkan koneksi eksplisit `database` pada `Artisan::call('queue:work', ['connection' => 'database', ...])` di [SystemCheckController.php](../../backend/laravel/app/Http/Controllers/Api/SystemCheckController.php) dan [ManualSensorSimulatorController.php](../../backend/laravel/app/Http/Controllers/Api/ManualSensorSimulatorController.php), menyetel `queue:work database --queue=parking` pada `queue-worker` di [docker-compose.yml](../../docker-compose.yml), serta mempertahankan `QUEUE_CONNECTION=database` di [setup-smart-parking.bat](../../setup-smart-parking.bat).
- Verifikasi: `make check` lulus (5 tes routing Python + validasi `docker compose config --quiet`), `file setup-smart-parking.bat` terkonfirmasi `ASCII text, with CRLF line terminators`.

## 2026-12-19 · Pembaruan `setup-smart-parking.bat` untuk Setup Windows di Laptop Lain

- Memperbarui [setup-smart-parking.bat](../../setup-smart-parking.bat) agar sinkron dengan alur `make deploy`: menyalin root `.env` dari `.env.example`, membaca port/kredensial dari `.env`, memperbarui template fallback `docker-compose.yml` (termasuk `queue-worker` dan `PARKING_MQTT_CONFIG_URL`), menulis file konfigurasi dalam UTF-8 tanpa BOM, menjalankan `RealTwoFloorGarageSeeder` otomatis saat tabel `parking_slots` kosong, menjalankan `queue-worker` setelah `composer install` + migrasi selesai agar tidak crash-loop pada fresh clone, membangun aset Vite (via `npm` lokal atau fallback container `node:20-alpine`), serta menambahkan smoke test HTTP di akhir setup.
- Audit kompatibilitas Windows PowerShell 5.1 & `cmd.exe`: memperbaiki crash `Split-Path -Parent $null` saat dipanggil via `Invoke-Expression`, mengganti `2>&1` + `$ErrorActionPreference = "Stop"` agar output stderr native `docker`/`npm` tidak menghentikan skrip, mengganti karakter non-ASCII, dan mengonversi line ending file ke **CRLF** (`ASCII text, with CRLF line terminators`).
- Menambahkan [smart-parking.bat](../../smart-parking.bat) (Windows CLI helper harian: `setup`, `start`, `up`, `stop`, `restart`, `status`, `logs`, `migrate`, `seed`/`seed-garage`, `seed-demo`, `assets`, `test`, `smoke`, `backup-db`, format `ASCII text, with CRLF line terminators`) dan mendokumentasikannya di [docs/deployment/README.md](../deployment/README.md).
- Verifikasi: `make check` lulus (5 tes routing Python + `docker compose config --quiet`), `file setup-smart-parking.bat` dan `file smart-parking.bat` mengonfirmasi `ASCII text, with CRLF line terminators`. Eksekusi langsung di mesin Windows belum dilakukan karena lingkungan saat ini Linux.

## 2026-12-14 · Sinkronisasi main dengan GitHub

- Menggabungkan pembaruan lokal `6446fc2` dan program sensor ultrasonik dari GitHub `161f170`. Konflik Dockerfile Python diselesaikan dengan memakai konfigurasi lokal yang menjalankan `parking_planner.main:app`.
- `make check` lulus lima tes routing dan validasi Compose setelah konflik diselesaikan. Verifikasi ini belum mencakup build image atau pengujian firmware pada perangkat.

## 2026-12-14 · Reload Dinamis Broker & Topik pada `mqtt-subscriber`

- Menambahkan endpoint `GET /api/system/mqtt-config` pada [SystemCheckController.php](../../backend/laravel/app/Http/Controllers/Api/SystemCheckController.php) dan [routes/api.php](../../backend/laravel/routes/api.php) yang menyajikan `mqtt_host`, `mqtt_port`, `mqtt_site`, `mqtt_topic_prefix`, dan pola `topic` langsung dari `system_settings` (dilindungi `X-Parking-Telemetry-Token` bila dikonfigurasi).
- Memperbarui [subscriber.py](../../algorithm/worker/subscriber.py) agar melakukan *polling* konfigurasi setiap **10 detik**: perubahan `mqtt_site` atau `mqtt_topic_prefix` langsung memicu `unsubscribe`/`subscribe` topik baru secara *live*, dan perubahan `mqtt_host`/`mqtt_port` langsung melakukan *reconnect* ke broker baru **tanpa edit `.env` maupun restart container**.
- Menambahkan `PARKING_MQTT_CONFIG_URL` pada `mqtt-subscriber` di [docker-compose.yml](../../docker-compose.yml).

## 2026-12-13 · Audit Auth Operator: Perbaikan Bug Logout & Halaman Profil (`/operator/profile`)

- **Bug kritis ditemukan & diperbaiki**: `OperatorAuthController::logout()` sebelumnya mengarahkan ke `route('operator.login')` padahal nama rutenya adalah **`login`** — menyebabkan error 500 `RouteNotFoundException` saat operator menekan **Keluar**.
- Menambahkan [OperatorProfileController.php](../../backend/laravel/app/Http/Controllers/OperatorProfileController.php) dan [profile.blade.php](../../backend/laravel/resources/views/operator/profile.blade.php) (dapat diakses dengan mengklik nama/avatar operator di pojok kanan atas topbar) untuk **ubah nama/email** dan **ganti kata sandi** (dengan validasi `current_password`).
- Verifikasi: `make test-laravel` lulus **20 tes / 180 asersi** (termasuk `test_operator_profile_update_password_change_and_logout`), `make check` lulus 5 tes routing & Compose, `make smoke` lulus.

## 2026-12-13 · CRUD Lengkap (Create, Read, Update, Delete) Parameter Topologi & Sensor

- Menambahkan **Update lantai** (`PUT /operator/floors/{floor}`) dan **Delete** untuk seluruh entitas di [OperatorDashboardController.php](../../backend/laravel/app/Http/Controllers/OperatorDashboardController.php) dan [routes/web.php](../../backend/laravel/routes/web.php): **`floors`**, **`nodes`**, **`edges`**, **`slots`**, dan **`sensors`** (dengan pengecekan aman *foreign key* + pesan peringatan ramah + penyegaran cache Redis otomatis).
- Menambahkan tombol **Edit & Hapus (`×` / `Hapus` dengan konfirmasi)** pada [topology.blade.php](../../backend/laravel/resources/views/operator/topology.blade.php).
- Verifikasi: `npm run build` lulus (`1,73 dtk`), `make test-laravel` lulus **19 tes / 167 asersi**, `make check` lulus 5 tes routing & Compose, `make smoke` lulus.

## 2026-12-13 · Kesiapan Deployment, Maintenance & Scale-Up (DevOps)

- Menambahkan template root [.env.example](../../.env.example) untuk kredensial PostgreSQL, port host, `PARKING_MQTT_SITE`, `PARKING_TELEMETRY_TOKEN`, dan `PARKING_UID`/`PARKING_GID`.
- Memperbarui [docker-compose.yml](../../docker-compose.yml): kredensial PostgreSQL kini terparameterisasi dan ditambahkan service **`queue-worker`** (*always-on* untuk antrean `parking`, dapat di-scale dengan `--scale queue-worker=N`).
- Menambahkan target [Makefile](../../Makefile): `make deploy`, `make seed-garage`, `make backup-db`, dan `make restore-db FILE=...`.
- Menambahkan runbook [docs/deployment/README.md](../deployment/README.md) dan mengabaikan `backups/` serta `.env` di `.gitignore`.
- Verifikasi: `make check` lulus (5 tes routing Python + `docker compose config --quiet`), `make smoke` lulus.

## 2026-12-13 · Perbaikan Bug Presisi Mikrodetik Timestamp `US-ENTRY` (`observed_at`)

- **Root cause nyata ditemukan**: `SystemCheckController::simulate()` dan `ManualSensorSimulatorController::trigger()` sebelumnya memakai `toIso8601String()` yang **memotong mikrodetik** menjadi detik bulat (`.000000`), sementara `DriverNavigation::open()` menyimpan `created_at` **dengan mikrodetik**. Akibatnya, event `US-ENTRY MEASURED` yang masuk pada detik yang sama **dibuang diam-diam** oleh validasi `$observedAt <= $session->created_at` sehingga sesi tetap `WAITING_FOR_MEASUREMENT` dan garis biru tidak muncul!
- **Perbaikan**: mengganti format timestamp menjadi `format('Y-m-d\TH:i:s.u\Z')` di [SystemCheckController.php](../../backend/laravel/app/Http/Controllers/Api/SystemCheckController.php) dan [ManualSensorSimulatorController.php](../../backend/laravel/app/Http/Controllers/Api/ManualSensorSimulatorController.php).
- **Bukti uji live setelah perbaikan**:
  - `TEST 1 (4.5m all free)`: **`SUCCESS` → Slot `E` (`['ENTRY-N1', 'N1-N2']`)**
  - `TEST 2 (far-slot 5.2m)`: **`SUCCESS` → Slot `O` Lantai 2 (`['ENTRY-N1', 'N1-L1-RAMP-UP', 'L1-RAMP-UP-L2-RAMP-UP', 'L2-RAMP-UP-N8', 'N8-N9']`)**
  - `TEST 3 (l2-obstacle N9 blocked)`: **`SUCCESS` → auto-reroute Slot `L` Lantai 2 (`['N8-N10', 'N10-N12']`)**
- Verifikasi: `make test-laravel` lulus **19 tes / 157 asersi**, `make check` lulus **5/5 tes algoritma & prototipe** + validasi Compose, `make smoke` lulus.

## 2026-12-13 · Halaman Sensor Health Check (`/operator/sensors-health`)

- Menambahkan [OperatorSensorHealthController.php](../../backend/laravel/app/Http/Controllers/OperatorSensorHealthController.php) (`GET /operator/sensors-health` & `GET /operator/sensors-health/data`) dan halaman [sensors-health.blade.php](../../backend/laravel/resources/views/operator/sensors-health.blade.php) di menu sidebar **`Sensor Health`**.
- Menampilkan 4 KPI (`Total`, `Online < 5 mnt`, `Stale 5–60 mnt`, `Offline`), filter status, tabel kesehatan per sensor (status terakhir, sumber `esp32`/`simulator`, waktu terakhir, jumlah event), serta *feed* **20 paket telemetri terbaru** yang auto-refresh tiap 5 detik.
- Verifikasi: `npm run build` lulus (`2,19 dtk`), `make test-laravel` lulus **19 tes / 151 asersi**, `make check` lulus 5 tes routing & Compose, `make smoke` lulus, `GET /operator/sensors-health (guest) -> HTTP 302`.

## 2026-12-13 · Halaman & Mode Maintenance Dinamis (HTTP 503)

- Menambahkan middleware [CheckParkingMaintenance.php](../../backend/laravel/app/Http/Middleware/CheckParkingMaintenance.php) (terdaftar di [bootstrap/app.php](../../backend/laravel/bootstrap/app.php)) dan halaman [maintenance.blade.php](../../backend/laravel/resources/views/errors/maintenance.blade.php).
- Menambahkan kontrol **Mode Maintenance** + **Pesan Kustom** langsung di **`Parameter Global`** (`/operator/settings`). Saat aktif, akses pengguna publik (`/`, `/preview`, `/api/parking/sessions`) mengembalikan **HTTP 503**, sedangkan panel operator (`/operator/*`), login (`/operator/login`), health check, dan ingest telemetri tetap aktif.
- Verifikasi: `npm run build` lulus (`1,81 dtk`), `make test-laravel` lulus **19 tes / 151 asersi** (termasuk `test_maintenance_mode_blocks_public_users_but_allows_operators`), `make check` lulus 5 tes routing & Compose, `make smoke` lulus.

## 2026-12-13 · 6 Skenario Pengujian Mendalam di `sensor_simulator.py`

- Menambahkan 6 skenario pengujian MQTT pada [sensor_simulator.py](../../algorithm/worker/sensor_simulator.py): `far-slot`, `l2-obstacle`, `ramp-blocked`, `rush-hour`, `bool-esp32`, dan `congestion-recover` (beserta menu interaktif `s1`–`s6` dan flag `--list-scenarios`).
- Verifikasi live: `python3 algorithm/worker/sensor_simulator.py --scenario bool-esp32 --delay 0.3` mengirim 5 payload boolean ESP32 (`length_m`, `detected: true/false`, `occupied: true/false`) ke EMQX `:1884`, dan seluruh 5 pesan diteruskan `mqtt-subscriber` ke Laravel dengan **`HTTP 201`**.

## 2026-12-13 · Simulator Perjalanan Pengemudi End-to-End di `/preview`

- Menambahkan [system-simulator.js](../../backend/laravel/resources/js/system-simulator.js) dan mengintegrasikannya ke halaman **`Simulasi Sistem & System Check`** (`/preview`, [route-preview.blade.php](../../backend/laravel/resources/views/parking/route-preview.blade.php)) dengan **blueprint 2 lantai live** + panel kontrol 5 langkah nyata:
  1. Buka sesi anonim di gerbang (`POST /api/parking/sessions`)
  2. Ukur kendaraan lewat sensor `US-ENTRY` (`4.5m` / `5.2m` / kustom → A* + Dijkstra & garis rute biru langsung muncul)
  3. Tracking mobil melintas via sensor langit-langit (`Maju 1 Titik` & **`▶ Auto-Jalan`**)
  4. Uji kemacetan & auto-reroute (`Macetkan N2` / `Buka N2`)
  5. Tutup sesi & lepas slot (`DELETE /api/parking/sessions/{id}`)
- Verifikasi: `npm run build` lulus (`1,20 dtk`), `make test-laravel` lulus **18 tes / 144 asersi**, `make check` lulus 5 tes routing & Compose, `make smoke` lulus.

## 2026-12-13 · Halaman User Bersih (MVP) & Pemindahan Panel Uji Sensor ke `/preview`

- Memindahkan penanda `data-manual-sensor-panel` dari halaman publik `/` ([navigate.blade.php](../../backend/laravel/resources/views/parking/navigate.blade.php)) ke halaman **`Simulasi Sistem`** (`/preview`, [route-preview.blade.php](../../backend/laravel/resources/views/parking/route-preview.blade.php)) sehingga halaman pengemudi bebas clutter pengujian.
- Menambahkan fitur produk MVP di `/` ([driver-navigation.js](../../backend/laravel/resources/js/driver-navigation.js)):
  - **Cari Mobil Saya** (`localStorage`: otomatis mengingat slot & lantai terakhir setelah sesi aktif).
  - **Estimasi Waktu Tempuh (ETA)** (`~XX dtk` di sebelah jarak rute pada banner navigasi gelap).
  - **Salin Info Slot Parkir** 1-klik pada kartu *digital parking pass*.
- Memperbarui [ManualSensorPanelTest.php](../../backend/laravel/tests/Feature/ManualSensorPanelTest.php) agar memverifikasi panel uji tidak tampil di `/` dan tampil di `/preview` saat aktif.
- Verifikasi: `npm run build` lulus (`1,29 dtk`), `make test-laravel` lulus **18 tes / 144 asersi**, `make check` lulus 5 tes routing & Compose, `make smoke` lulus.

## 2026-12-13 · Jenis Slot Dinamis (`VIP`, `EV`, dll.) & Audit Parameter Sistem

- Menambahkan CRUD jenis slot dinamis (`POST /operator/settings/slot-types`, `DELETE /operator/settings/slot-types/{code}`) di [OperatorSettingsController.php](../../backend/laravel/app/Http/Controllers/OperatorSettingsController.php) dan bagian **`4. Kelola Jenis Slot Dinamis`** pada [settings.blade.php](../../backend/laravel/resources/views/operator/settings.blade.php).
- Mengganti validasi statis `Rule::in(['SMALL', 'MEDIUM', 'LARGE'])` di [OperatorDashboardController.php](../../backend/laravel/app/Http/Controllers/OperatorDashboardController.php) dan dropdown di [topology.blade.php](../../backend/laravel/resources/views/operator/topology.blade.php) agar otomatis membaca jenis slot dinamis dari `system_settings`.
- Menjaga kompatibilitas FastAPI di [ParkingRoutePlanner.php](../../backend/laravel/app/Services/ParkingRoutePlanner.php): jenis kustom di luar `SMALL/MEDIUM/LARGE` dikirim sebagai `null` sehingga FastAPI tetap memilih slot berdasarkan kecocokan dimensi fisik (`length_m × width_m`) tanpa error `HTTP 422`.
- Verifikasi: `npm run build` lulus (`1,60 dtk`), `make test-laravel` lulus **18 tes / 140 asersi**, `make check` lulus 5 tes routing & Compose, `make smoke` lulus.

## 2026-12-13 · Standar Dimensi Slot Parkir Massal di Parameter Global

- Menambahkan parameter global standar panjang & lebar slot per kelas (`SMALL`, `MEDIUM`, `LARGE`) di [OperatorSettingsController.php](../../backend/laravel/app/Http/Controllers/OperatorSettingsController.php) dan [settings.blade.php](../../backend/laravel/resources/views/operator/settings.blade.php) lengkap dengan opsi **`Terapkan massal ke seluruh slot aktif`** (otomatis memperbarui seluruh `parking_slots` sesuai kelasnya dan menyegarkan cache Redis).
- Verifikasi: `npm run build` lulus (`1,48 dtk`), `make test-laravel` lulus **18 tes / 136 asersi**, `make smoke` lulus.

## 2026-12-13 · Halaman Parameter Global Dinamis (`/operator/settings`)

- Menemukan ambang klasifikasi kendaraan (`5.0 m`, lebar `2.0/3.0 m`) sebelumnya masih *hardcode* di `ParkingRoutePlanner::classifyLength()`.
- Menambahkan [OperatorSettingsController.php](../../backend/laravel/app/Http/Controllers/OperatorSettingsController.php) dan [settings.blade.php](../../backend/laravel/resources/views/operator/settings.blade.php) di menu sidebar **`Parameter Global`** (`/operator/settings`) berbasis tabel `system_settings`.
- Mengubah seluruh parameter global menjadi dinamis tanpa restart container/edit `.env`: batas minimum/maksimum panjang valid, **batas bawah kelas `LARGE`** (mis. `10 m`), asumsi lebar `SMALL`/`LARGE`, durasi sesi (`session_minutes`), jeda antrean gerbang (`queue_retry_seconds`), dan *toggle* panel uji sensor manual di `/`.
- Menyambungkan [ParkingRoutePlanner.php](../../backend/laravel/app/Services/ParkingRoutePlanner.php), [DriverNavigation.php](../../backend/laravel/app/Services/DriverNavigation.php), [ParkingRouteController.php](../../backend/laravel/app/Http/Controllers/ParkingRouteController.php), dan [route-preview.blade.php](../../backend/laravel/resources/views/parking/route-preview.blade.php) ke pengaturan dinamis tersebut.
- Verifikasi: `npm run build` lulus (`1,99 dtk`), `make test-laravel` lulus **18 tes / 134 asersi** (termasuk `test_operator_can_update_global_classification_parameters` dengan batas `10 m`), `make check` lulus 5 tes routing & Compose, `make smoke` lulus, `GET /operator/settings (guest) -> HTTP 302`.

## 2026-12-13 · Dukungan Payload Boolean (`true`/`false`) & Verifikasi Algoritma 2 Lantai

- Memperbarui [SensorTelemetryController.php](../../backend/laravel/app/Http/Controllers/Api/SensorTelemetryController.php) agar menerima payload sederhana ESP32:
  - Ultrasonik `ENTRY` (`GATE_LENGTH`): cukup kirim **`length_m`** (otomatis dipetakan ke `MEASURED`).
  - Ultrasonik langit-langit (`INTERSECTION_OBSTACLE`): cukup kirim **`detected: true/false`** (`true` → `PASSING`, `false` → `CLEAR`).
  - LDR slot (`SLOT_OCCUPANCY`): cukup kirim **`occupied: true/false`** atau **`detected: true/false`** (`true` → `OCCUPIED`, `false` → `AVAILABLE`).
- Verifikasi algoritma terhadap prototipe [single_floor](../../algorithm/prototypes/single_floor): **5/5 tes unit Python lulus** (`test_routing.py` & `test_slot_selection.py`).
- Uji live 2 lantai melalui `/parking/preview`: panjang `4.5 m` (`SMALL`) → **Slot `E`**, panjang `5.2 m` (`LARGE`) → **Slot `H`**.
- Uji live payload boolean (`US-N2 detected:true/false`, `LDR-A occupied:false`) → semuanya `accepted: true`.
- `make test-laravel` lulus **17 tes / 129 asersi**, `make smoke` lulus.

## 2026-12-13 · Uji End-to-End Web ↔ EMQX Broker MQTT

- `GET /api/system/health` mengembalikan `ok: true` untuk semua layanan (`database`, `redis/cache`, `planner`, `mqtt`).
- Publish `US-N2` → **`BLOCKED`** via `sensor_simulator.py` (EMQX `:1884`) langsung muncul di `GET /api/parking/topology` (`['N1-N2', 'N2-N1', 'N2-N4', 'N4-N2']`).
- Publish `US-N2` → **`CLEAR`** langsung membersihkan `blocked_edge_codes` kembali menjadi `[]`.
- Publish `US-N2` → **`PASSING`** (live tracking) terkirim via `paho-mqtt` dan diteruskan `mqtt-subscriber` ke Laravel tanpa error.

## 2026-12-13 · Halaman Pengaturan Broker MQTT & Endpoint Device (`/operator/mqtt`)

- Menambahkan migrasi `2026_12_13_000006_create_system_settings_table.php` dan [OperatorMqttController.php](../../backend/laravel/app/Http/Controllers/OperatorMqttController.php) (`GET /operator/mqtt`, `PUT /operator/mqtt`, `POST /operator/mqtt/test`).
- Menambahkan halaman [mqtt.blade.php](../../backend/laravel/resources/views/operator/mqtt.blade.php) di sidebar operator (`MQTT & Device`) lengkap dengan konfigurasi broker internal/publik/WebSocket, `site`, prefix topik, HTTP ingest endpoint, tombol **Tes Koneksi Broker**, contoh payload JSON ESP32, dan tabel topik publish MQTT untuk seluruh 32 sensor aktif.
- Menyambungkan [SystemCheckController.php](../../backend/laravel/app/Http/Controllers/Api/SystemCheckController.php) agar mengecek koneksi TCP broker menggunakan pengaturan dinamis dari `system_settings`.
- Catatan keamanan: `PARKING_TELEMETRY_TOKEN` tetap dikelola lewat variabel environment server (tidak disimpan/ditampilkan di log maupun UI).

## 2026-12-13 · Menu Simulasi Sistem & System Check Live (termasuk Broker MQTT)

- Mengubah menu sidebar operator dari `Simulasi Rute` menjadi **`Simulasi Sistem`** di [layouts/operator.blade.php](../../backend/laravel/resources/views/layouts/operator.blade.php).
- Menambahkan [SystemCheckController.php](../../backend/laravel/app/Http/Controllers/Api/SystemCheckController.php) (`GET /api/system/health` untuk mengecek **PostgreSQL**, **Redis/Cache**, **FastAPI Planner**, dan socket TCP **EMQX MQTT Broker** `emqx:1883` beserta latensi `ms`, serta `POST /api/system/simulate` untuk mengirim event sensor uji coba ke pipeline ingest asli).
- Meningkatkan halaman `/preview` ([route-preview.blade.php](../../backend/laravel/resources/views/parking/route-preview.blade.php)) menjadi dashboard **Simulasi Sistem & System Check** lengkap sambil tetap mempertahankan form uji rute A* + Dijkstra (`POST /parking/preview`).
- Memperbaiki [ParkingRouteController.php](../../backend/laravel/app/Http/Controllers/ParkingRouteController.php) agar otomatis mencari gate `L1-ENTRY`, `ENTRY`, atau node `ENTRY` mana pun yang aktif.
- Verifikasi: `npm run build` lulus (`1,66 dtk`), `GET /api/system/health` mengembalikan `ok: true` untuk semua 4 layanan (`database: 76ms`, `redis/cache: 2ms`, `planner: 6ms`, `mqtt: 1ms`), `make test-laravel` lulus **17 tes / 129 asersi**, `make check` lulus 5 tes routing & Compose, `make smoke` lulus.

## 2026-12-13 · Sinkronisasi Simulator MQTT (`sensor_simulator.py`) ke Denah 2 Lantai

- Menyelaraskan [sensor_simulator.py](../../algorithm/worker/sensor_simulator.py) dari prototipe 1 lantai lama ke 32 sensor denah 2 lantai (`real-two-floor-garage-v1`): `US-ENTRY`, 15 sensor ultrasonik langit-langit (`US-N1`–`US-N14`, `US-RAMP-L1-L2`) dengan dukungan status **`PASSING` / `CLEAR` / `BLOCKED`**, serta 16 sensor LDR (`LDR-A`–`LDR-P`).
- [subscriber.py](../../algorithm/worker/subscriber.py) sudah kompatibel langsung melalui topik wildcard `smart-parking/demo/sensors/+/telemetry`.
- Verifikasi *end-to-end*: `python3 algorithm/worker/sensor_simulator.py --sensor US-N1 --status CLEAR` terkirim via `paho-mqtt` ke EMQX (`:1884`), diteruskan `mqtt-subscriber`, dan diterima Laravel dengan **`HTTP 201`**.

## 2026-12-13 · Peningkatan UI/UX Halaman Pengemudi (`/`) & Kartu Antrean Gerbang

- Memperbarui [navigate.blade.php](../../backend/laravel/resources/views/parking/navigate.blade.php): kartu **Antrean Gerbang** (amber + spinner otomatis saat `HTTP 409`), kartu **Info Sesi Aktif** bergaya *digital parking pass* (menampilkan posisi, ukuran kendaraan, dan indikator live sync), serta legenda warna denah yang sesuai blueprint (`L1` kuning, `L2` cyan, dipesan, terisi, sensor ultrasonik).
- Verifikasi: `npm run build` lulus (`1,44 dtk`), `make test-laravel` lulus **17 tes / 129 asersi**, `make smoke` lulus.

## 2026-12-13 · Dual-Fungsi Sensor Ultrasonik (Gate + Ceiling Tracking `PASSING` & Auto-Reroute `BLOCKED`)

- Menambahkan dukungan status **`PASSING`** pada `INTERSECTION_OBSTACLE` di [SensorTelemetry.php](../../backend/laravel/app/Services/SensorTelemetry.php) dan `DriverNavigation::trackVehiclePass()` agar sensor ultrasonik langit-langit (`US-N1` s.d. `US-N14`) **menggerakkan marker kendaraan live di peta tanpa memblokir ruas**, sementara status **`BLOCKED`/`CLEAR`** tetap otomatis memicu reroute A* + Dijkstra.
- Menambahkan 14 sensor ultrasonik langit-langit (`US-N1`–`US-N7` di `L1`, `US-N8`–`US-N14` di `L2`) pada [RealTwoFloorGarageSeeder.php](../../backend/laravel/database/seeders/RealTwoFloorGarageSeeder.php).
- Menambahkan tombol simulasi **`LEWAT`** (`PASSING`), **`LANCAR`** (`CLEAR`), dan **`MACET`** (`BLOCKED`) di panel uji sensor manual pada [ManualSensorSimulatorController.php](../../backend/laravel/app/Http/Controllers/Api/ManualSensorSimulatorController.php) dan [driver-navigation.js](../../backend/laravel/resources/js/driver-navigation.js).
- Verifikasi: `npm run build` lulus (`2,38 dtk`), re-seed berhasil (32 sensor aktif), `make test-laravel` lulus **17 tes / 129 asersi** (termasuk `test_ceiling_ultrasonic_passing_tracks_vehicle_without_blocking_edge`), `make check` lulus 5 tes routing & Compose, `make smoke` lulus.

## 2026-12-13 · Audit, Perapian & Mode Hybrid-Dinamis Halaman Staff/Operator

- Menghapus blok `$request->validate([])` kosong di `OperatorDashboardController::storeEdge()`.
- Merapikan label & petunjuk tab **`Denah Live`** pada [topology.blade.php](../../backend/laravel/resources/views/operator/topology.blade.php) agar jujur dan sesuai perilaku blueprint (klik slot untuk edit cepat lewat *Quick Inspector* AJAX + tab khusus untuk CRUD).
- Menjadikan [parking-map.js](../../backend/laravel/resources/js/parking-map.js) **hybrid-dinamis**: slot bawaan `A–H` (`L1`) & `I–P` (`L2`) tetap presisi sesuai blueprint, slot tambahan baru otomatis dirender pada baris `SLOT TAMBAHAN`, dan lantai baru (`L3+`) otomatis dirender secara dinamis dari koordinat node/edge.
- Verifikasi: `npm run build` lulus (`1,98 dtk`), `make test-laravel` lulus **16 tes / 121 asersi**, `make check` lulus 5 tes routing & Compose, `make smoke` lulus, `GET /operator/login -> HTTP 200`, `GET /operator` & `/operator/topology` tanpa login redirect `HTTP 302`.

## 2026-12-13 · Revisi Alur Jalan Satu Arah Blueprint L1 & L2

- Memperbaiki arah panah lalu lintas pada [parking-map.js](../../backend/laravel/resources/js/parking-map.js) agar konsisten satu arah tanpa panah beradu: jalur utama tengah lurus ke atas (`ENTRY → N1 → EXIT`), lajur bawah bercabang ke kiri (`E`/`N2`) dan kanan (`F/G/H`/`N3`), *outer loop* kiri dan kanan naik (`N2→N4→N6` & `N3→N5→N7`), lajur tengah & atas mengalir masuk ke `EXIT`, koridor atas tersambung penuh ke `RAMP DOWN` & `EXIT` kiri, serta lajur `RAMP UP` dipindah rapi di bawah blok `[F, G, H]` (dan cerminnya pada `L2`).
- Verifikasi: `npm run build` lulus (`1,69 dtk`), `make smoke` lulus.

## 2026-12-13 · Presisi Posisi Jalan & Slot Blueprint Lantai 1 (`A–H`) dan Lantai 2 (`I–P`)

- **Root cause**: pada versi sebelumnya, posisi jalan dari koordinat node graf (`N2/N4` di `x=1.8`, `N3/N5` di `x=5.2`) memotong tepat di atas petak slot `A/E` dan `B/F`.
- Memperbarui [parking-map.js](../../backend/laravel/resources/js/parking-map.js) dengan tata letak blueprint presisi (`820×560`) di mana seluruh **jalur jalan berada di luar/sekeliling 4 pulau parkir berdinding ganda** (kiri `[A]/[E]`, kanan `[B,C,D]/[F,G,H]` pada `L1`; cermin `[I,J,K]/[M,N,O]` dan `[L]/[P]` pada `L2`), panah arah lalu lintas, *median planter* hijau, label jarak, `EXIT`, `RAMP UP/DOWN`, `ENTRY` + `Polisi tidur` + `Sensor Ultrasonik` merah.
- Menyesuaikan lebar slot `LARGE` pada [RealTwoFloorGarageSeeder.php](../../backend/laravel/database/seeders/RealTwoFloorGarageSeeder.php) menjadi **`5.5 × 3.0 m`** (dan `MEDIUM` **`4.8 × 2.8 m`**) sesuai gambar detail.
- Verifikasi: `npm run build` lulus (`1,53 dtk`), re-seed berhasil, `make test-laravel` lulus **16 tes / 121 asersi**, `make smoke` lulus.

## 2026-12-13 · Penerapan Denah Asli 2 Lantai (`A–H` Lantai 1, `I–P` Lantai 2)

- Menambahkan [RealTwoFloorGarageSeeder](../../backend/laravel/database/seeders/RealTwoFloorGarageSeeder.php) sesuai gambar denah asli yang diunggah pengguna: **2 lantai** (`L1`, `L2`), **33 node** (`ENTRY`, `N1–N7`, `N8–N14`, `L1-RAMP-UP`, `L2-RAMP-UP`, dan 16 node slot), **72 ruas dua arah** dengan jarak aktual dari gambar, **16 slot** (`A–H` kuning di Lantai 1, `I–P` cyan di Lantai 2) dengan dimensi `5.5×2.0 m` (`LARGE`) dan `4.8×2.8 m` (`MEDIUM`), serta **18 sensor** (`US-ENTRY`, `US-RAMP-L1-L2`, dan `LDR-A` s.d. `LDR-P`).
- Memperbarui [parking-map.js](../../backend/laravel/resources/js/parking-map.js) (`820×560`) agar menampilkan elemen sesuai denah asli: *median planter* taman hijau di antara dua blok parkir, **Sensor Ultrasonik** merah + **Polisi Tidur** di gerbang `ENTRY`, tanda **`EXIT ↑`** di atas, **`RAMP DOWN`** / **`RAMP → L2`**, serta proporsi panjang petak `LARGE` (lebih panjang) vs `MEDIUM`.
- Verifikasi: `npm run build` lulus (`1,91 dtk`), seed `real-two-floor-garage-v1` berhasil di PostgreSQL aktif, `GET /api/parking/topology` mengembalikan 2 lantai / 33 node / 72 ruas / 16 slot (`A–P`), `make test-laravel` lulus **16 tes / 121 asersi**, `make smoke` lulus.

## 2026-12-13 · Desain Ulang Denah Parkir Arsitektural (Top-Down Garage Blueprint)

- Mengubah renderer [parking-map.js](../../backend/laravel/resources/js/parking-map.js) dari bentuk kotak/graf node menjadi denah parkir *top-down* profesional (`760×480`): lantai beton berpola *grid*, dinding keliling & pilar sudut, lajur aspal gelap *orthogonal* 90° dengan marka garis putus-putus putih, palang gerbang masuk (*boom barrier*) + pos karcis, *ramp* berpola garis peringatan, serta petak parkir berbentuk U terbuka ke lajur dengan garis kuning, *wheel-stop*, lampu **LED sensor ultrasonik IoT** (hijau kosong / merah terisi / amber dipesan / teal tujuan), dan siluet mobil *top-down* pada slot yang terisi/dipesan.
- Verifikasi: `npm run build` lulus (`1,17 dtk`), `make test-laravel` lulus **16 tes / 121 asersi**, `make smoke` lulus.

## 2026-12-13 · Perbaikan Denah SVG, UI Pengemudi Ramah Pengguna & Editor Dinamis Operator

- **Root cause denah rusak ditemukan**: pada topologi aktif (`2026-08-29-layout-v1`), beberapa slot berbagi `anchor_node_code` (mis. `B/C/D` → `N5`, `F/G/H` → `N3`) sehingga peta lama menimpa slot dan menyembunyikannya. Ruas dua arah juga tergambar ganda dengan label jarak bertumpuk.
- **Renderer denah bersama** (`resources/js/parking-map.js`): menempatkan slot pada koordinat node `SLOT` aslinya (fallback berdampingan tanpa menimpa bila berbagi anchor), menggabungkan ruas dua arah, menampilkan jalur parkir bergaya arsitektural, gerbang masuk, ramp antar lantai, panah rute beranimasi, serta interaksi klik slot & *drag-and-drop* node.
- **UI Pengemudi (`/`)**: menambahkan pratinjau denah live di layar awal, filter slot (`Semua`, `Kosong`, `Kecil`, `Sedang`, `Besar`), kartu detail slot saat diketuk, *stepper* 4 langkah IoT, label bahasa Indonesia ramah pengguna, dan panah *turn-by-turn* dinamis.
- **UI Operator (`/operator` & `/operator/topology`)**: menambahkan denah live di dashboard, editor bertab (`Denah Live`, `Slot`, `Ruas`, `Simpang & Lantai`, `Sensor IoT`), *drag-and-drop* koordinat node dengan *snap grid* 0.5 m & *auto-save* AJAX JSON, *quick inspector* samping, pencarian slot, serta endpoint baru tambah lantai, simpang, ruas (termasuk dua arah), dan sensor.
- **Verifikasi**: `npm run build` lulus (2,71 dtk), `make test-laravel` lulus **16 tes / 121 asersi** (termasuk `test_operator_can_create_floor_node_edge_sensor_and_update_via_json`), `make check` lulus 5 tes routing & validasi Compose, `make smoke` lulus.
- **Belum diuji**: interaksi *drag-and-drop* visual manual di browser desktop/ponsel.

## 2026-12-13 · Panel Uji Sensor Manual (sementara) & MVP UI Pengemudi

- Merancang ulang halaman pengemudi `/` menjadi layout *mobile app MVP* (`480px`, angka besar slot kosong + *progress bar* okupansi per lantai, tombol kartu gerbang sentuh, banner navigasi *turn-by-turn* gelap di atas, tombol lantai mengambang di dalam peta, dan *bottom action sheet*). Menghapus tab `Simulasi` dari navbar publik (tetap tersedia di sidebar operator dan `/preview`).
- Menambahkan **Panel Uji Sensor Manual (Sementara)** (`ManualSensorSimulatorController`: `GET /api/parking/manual-sensors` dan `POST /api/parking/manual-sensors/trigger`) yang masuk lewat `SensorTelemetry::ingest` asli (`source: manual_ui`) dan langsung memproses antrean `parking` agar rute berubah seketika saat menguji UI.
- Dikendalikan satu flag **`PARKING_MANUAL_SENSOR_PANEL`** di `config/parking.php` (default aktif di non-production, otomatis nonaktif di `production`). Saat dimatikan (`false`), panel tidak dirender dan kedua endpoint mengembalikan `404`.
- Verifikasi: `npm run build` lulus (899 ms), `make test-laravel` lulus **15 tes / 106 asersi** (termasuk `ManualSensorPanelTest`), `make check` lulus 5 tes routing & Compose, `make smoke` lulus.

## 2026-12-13 · Adaptasi desain Nazox Admin pada panel operator

- Mengadaptasi bahasa desain template `/home/ahmad/Downloads/Tugas-Akhir-SmartParking-V-1.0/Template/Admin` (Nazox: sidebar gelap `#252b3b`, aksen indigo `#5664d2`, latar `#f1f5f7`, topbar putih, login *split-screen*) langsung ke Laravel 12 + Tailwind CSS v4 tanpa membawa dependensi lama Laravel 7/Bootstrap 4/jQuery.
- Menambahkan layout `layouts/operator.blade.php` dengan drawer mobile responsif, memperbarui `operator/login.blade.php` (*split-screen*), `operator/dashboard.blade.php` (4 kartu KPI + tabel sensor & revisi 2 kolom), dan `operator/topology.blade.php` (editor parameter 2 kolom).
- Verifikasi: `npm run build` lulus (959 ms), `make test-laravel` lulus **13 tes / 89 asersi**, `make check` lulus 5 tes routing & Compose, `make smoke` lulus.

## 2026-12-13 · Panel Admin/Operator (`/operator` & `/operator/topology`)

- Menambahkan autentikasi operator (`OperatorAuthController`: `/operator/login` bernama `login`, logout POST), dashboard monitoring IoT + ringkasan copilot baca saja (`OperatorDashboardController::index` di `/operator`), serta editor parameter fasilitas (`/operator/topology`) untuk mengubah panjang/lebar/kelas/status slot, menambah slot baru, mengubah jarak/status aktif ruas, koordinat simpang `(x, y)`, dan pemetaan sensor.
- Setiap perubahan slot/ruas/simpang otomatis membersihkan cache geometri Redis (`parking:topology:geometry:*`) agar peta di ponsel pengemudi langsung ter-update.
- Memperbaiki akses kunci opsional (`?? null`) pada `updateSlot` dan `updateSensor` saat field nullable tidak dikirim.
- Verifikasi: `npm run build` lulus (885 ms); `make test-laravel` lulus **13 tes / 89 asersi** (termasuk `OperatorDashboardTest` yang memverifikasi redirect `auth`, HTTP 401 copilot tanpa login, login operator, dashboard, dan CRUD slot/ruas/simpang/sensor); `make check` lulus 5 tes routing & Compose; `make smoke` lulus.
- Belum diuji: interaksi visual manual di browser untuk form editor dan pembuatan akun operator produksi (seeder lokal `DatabaseSeeder` masih memakai `User::factory()`).

## 2026-12-13 · SP-05 Implementasi UI Web Pengemudi (multi-user)

- Membangun layout bersama Tailwind CSS v4 (`layouts/app.blade.php` + token warna & animasi di `resources/css/app.css`), halaman navigasi pengemudi di `/` (`parking/navigate.blade.php` + `resources/js/driver-navigation.js`), dan menyegarkan halaman simulasi cepat di `/preview` sambil mempertahankan `POST /parking/preview`.
- Menambahkan endpoint baca-saja `GET /api/parking/topology` (`ParkingTopologyController`) dengan cache singkat geometri statis (Redis/Cache fallback ke DB), status okupansi/reservasi slot dinamis, serta kode ruas `BLOCKED` aktif. Menangani tabel belum tersedia secara aman (`Schema::hasTable`).
- Mendukung kebutuhan multi-user gedung parkir: deep-link `?gate=...` untuk QR per gerbang, sesi anonim terisolasi per perangkat di `localStorage`, penanganan antrean gerbang `HTTP 409` otomatis, polling `3 detik ± 500 ms` jitter yang berhenti saat tab tersembunyi, *exponential backoff* saat koneksi putus, Screen Wake Lock opsional, dan denah SVG dinamis untuk *N* lantai dengan animasi perpindahan titik kendaraan.
- Verifikasi: `npm run build` (Node 24 via NVM) sukses dalam 1,07 dtk; `make test-laravel` lulus 10 tes dan 64 asersi (termasuk `DriverWebUiTest` baru); `make check` lulus 5 tes routing dan validasi Compose; `make smoke` lulus HTTP 200 dan `{"status":"ok"}`; `GET /api/parking/topology` dan `GET /preview` terverifikasi langsung.
- Batas pengujian: uji visual interaktif di browser ponsel nyata dan demo reroute MQTT live lewat UI browser masih menunggu pengecekan manual bersama `make route-worker`.

## 2026-12-13 · SP-04 Sesi, MQTT, dan reroute

- Laravel menyediakan API sesi dengan bearer token anonim, pengukuran gerbang, konfirmasi simpang, dan penutupan. PostgreSQL menjaga alokasi slot atomik. Worker antrean `parking` menyimpan nomor revisi, alasan, tujuan, koordinat, lantai, transisi ramp, dan jarak.
- Subscriber MQTT Compose memasukkan pengukuran ultrasonik, okupansi LDR, dan status jalur ke Laravel. Pelacakan UUID dan waktu observasi mencegah duplikat serta pembacaan lama mengubah kondisi aktif.
- Uji dengan database, API, dan topik MQTT sementara menghasilkan rute 32 m dari gerbang ke `L2-A01`. Ramp terblokir menghasilkan `NO_ROUTE`, CLEAR terlambat diabaikan, dan CLEAR baru menghasilkan rute 27 m dari `L1-J1`. LDR memicu perubahan rute, UUID yang dikirim ulang tetap satu baris, dan bearer token yang salah ditolak. Dua worker paralel mengalokasikan `L1-B01` hanya kepada satu sesi.
- Uji awal memperlihatkan perlunya timezone UTC pada koneksi Laravel dan `artisan serve --no-reload` untuk mempertahankan environment database uji. Dua event dan sesi fixture yang sempat masuk database pengembangan dibersihkan berdasarkan ID. Pemeriksaan akhir menemukan nol baris fixture tersisa dan nol database uji.
- `make test-laravel` lulus 7 tes dan 41 asersi, termasuk kegagalan FastAPI dan dua sensor yang memantau satu ruas. `make check` lulus 5 tes routing dan validasi Compose. `make smoke` lulus. Subscriber berjalan di Compose. Gunakan `make route-worker` untuk menjalankan worker antrean selama demo.
- Serah terima ke SP-05 tersedia pada [checklist SP-04](../development/plans/SP-04-sesi-mqtt-dan-reroute.md#serah-terima) dan [kontrak API sesi](roles/backend-data.md#api-sesi-pengemudi). Pengujian memakai simulator MQTT dan denah demo. Perangkat fisik, Reverb, serta navigasi web penuh belum tercakup.

## 2026-12-13 · Audit folder dan karantina lokal

- Memeriksa rute Laravel, import Python, target Make, dan konfigurasi Docker. Memindahkan virtualenv prototipe lama serta PID yang telah diarsipkan ke `tidak_terpakai_sementara/`. Menyalin template Laravel bawaan dari commit awal ke karantina untuk pemulihan. Snapshot, log, dan kode prototipe aktif tetap tersedia pada lokasi masing-masing.
- Audit lanjutan `algorithm/prototypes/single_floor/` mencocokkan source dan konfigurasi dengan import, target Make, dan dokumen referensi. Enam bytecode dari path modul lama dipindahkan ke karantina. `vendor/` dipertahankan karena masih menjadi jalur dependensi Psycopg. Konfigurasi Compose prototipe valid. Bootstrap, empat tes graf, dan delapan skenario lulus pada PostgreSQL sementara.
- README karantina mencatat lokasi asal dan alasan. Aturan ignore Git dan panduan agent menjelaskan penggunaan karantina lokal.
- `make check` lulus lima tes planner serta validasi Compose. `make test-laravel` lulus empat tes dengan sepuluh asersi. `make smoke` lulus untuk Laravel dan FastAPI. Pemeriksaan ignore memastikan artefak karantina tidak muncul dalam daftar perubahan Git.

## 2026-12-13 · SP-03 Penataan repo dan integrasi algoritma prototipe

- Menamai paket aktif `algorithm/parking_planner/`, memindahkan prototipe TA ke `algorithm/prototypes/single_floor/`, dan menyimpan keluaran di `algorithm/runtime/single_floor/`. Prototipe dikelompokkan menjadi `engine/`, `interfaces/`, `tools/`, dan `tests/`. Lingkungan virtual lama diarsipkan di runtime karena skrip virtualenv memuat path absolut. README proyek dan backend memetakan struktur baru.
- FastAPI dan prototipe memakai rumus skor slot serta inti Dijkstra bersama. Pada peta satu lantai dengan slot tersedia, kelas `SMALL` menghasilkan slot E, skor 11,1, dan rute 6 m. Kelas `LARGE` menghasilkan slot F, skor 11,3, dan rute 8 m. Slot, skor, simpang, dan jarak cocok dengan hasil prototipe. Payload lama, pilihan target, dan target terblokir teruji.
- Migrasi kelas slot dan dua kali seed demo berjalan di PostgreSQL. Submit form Laravel melalui HTTP menghasilkan `L1-B01` dengan rute 10 m untuk panjang 4,5 m, `L2-A01` dengan rute 32 m untuk panjang 5,2 m, dan status tanpa rute untuk panjang 8 m. Lebar kendaraan pada preview masih berbasis asumsi demo.
- `make check` lulus lima tes. `make test-laravel` lulus empat tes dan sepuluh asersi. `make smoke` lulus. Empat tes graf dan delapan skenario prototipe lulus di PostgreSQL sementara. Sesi anonim, subscriber MQTT, dan navigasi indoor penuh masih berada di SP-04 dan SP-05.

## 2026-12-13 · SP-02 Fondasi Laravel dan PostgreSQL

- Memastikan Laravel menunjuk database pengembangan PostgreSQL di Compose. Build ulang image PHP dari awal dihentikan ketika pengunduhan dan kompilasi dependensi masih berjalan. Setelah FastAPI diperbarui ke image SP-01, `make -o up dev` menyelesaikan Composer, pembuatan `APP_KEY`, empat migrasi normal, dan build Vite menggunakan container Laravel yang sudah berjalan serta Node 24 dari NVM.
- `make seed-demo` dua kali menghasilkan 1 revisi, 2 lantai, 6 simpang, 5 ruas, 1 slot, dan 1 sensor dengan baris dan identitas yang sama. Database pengembangan memberi rute 32 m dari `L1-ENTRY` ke `L2-A01` lewat ramp untuk kendaraan demo `CAR`.
- Pada database PostgreSQL sementara, adapter Laravel mengembalikan `SUCCESS` saat ramp terbuka, `NO_ROUTE` saat `L1-RAMP-L2-RAMP` diblokir, dan `SUCCESS` setelah periode blokir berakhir. Database sementara dibersihkan setelah uji.
- `make test-laravel` lulus dua tes dan `make check` lulus dua tes routing serta validasi Compose. `make smoke` lulus dengan HTTP 200 pada Laravel dan `{"status":"ok"}` dari FastAPI. Rangkaian build PHP dari image dasar belum selesai diuji. Sesi pengemudi dan penyelarasan aturan kelas kendaraan masuk tahap berikutnya.

## 2026-12-13 · SP-01 Perapian folder algoritma

- Keluaran prototipe sekarang ditulis ke `algorithm/TMP/prototype/`. Lima snapshot dan dua log lama dipindahkan. Dua PID yang sudah tidak aktif diarsipkan di bawah folder tersebut. `SMART_PARKING_RUNTIME_DIR` dapat dipakai untuk keluaran uji terpisah.
- Pengecekan Git mengonfirmasi bahwa direktori runtime, cache, virtualenv, dan dependensi lokal diabaikan. Satu `.pyc` dikeluarkan dari indeks Git. `make check` lulus dua tes routing dan validasi Compose.
- `docker compose build algorithm` lulus. Container image mandiri memberi `{"status":"ok"}` pada `/health` tanpa bind mount. Proyek Compose uji juga sehat dengan hanya source `/app/app` terpasang dalam mode baca.
- Pada PostgreSQL 16 uji terpisah, empat tes graf dan delapan skenario prototipe lulus. Endpoint kesehatan API dan Streamlit merespons. Kelima snapshot JSON, dua log, dan dua PID terbentuk di direktori runtime.
- Pemasangan manifest prototipe pada virtualenv Python 3.12 yang bersih lulus. `pip check` melaporkan dependensi konsisten. Impor Psycopg, Streamlit, dan Streamlit Autorefresh berhasil tanpa direktori vendor.
- Template Dockerfile, ignore build, dan konfigurasi Compose Python dari setup Windows cocok dengan file utama setelah dirender di Linux. Eksekusi lengkap di Windows belum diuji. Proyek Compose utama tetap berjalan dengan container yang sudah ada. SP-02 masih mencakup setup Laravel dan migrasi PostgreSQL.

## 2026-12-12 · SP-00 Dokumentasi dan baseline

- Menyimpan [rencana induk](../development/SMART_PARKING_MASTER_PLAN.md) dan tujuh checklist tahap. Panduan pengembangan dan backlog menautkan rencana induk.
- `make check` lulus dua tes routing dan validasi Compose. `make status` menampilkan enam layanan berjalan. FastAPI, PostgreSQL, Redis, dan EMQX berstatus sehat.
- `make smoke` berhenti pada HTTP 500 dari Laravel. Cek langsung `/health` FastAPI memberi `{"status":"ok"}`. `php artisan migrate:status` melaporkan tabel migrasi belum tersedia. Setup Laravel, migrasi, seed, serta verifikasi alur Laravel ke FastAPI masuk SP-02.

## 2026-12-12 · Lingkungan Docker IoT

- Memisahkan Compose sebagai proyek `smartparking-bela` dengan jaringan dan volume sendiri. Web memakai 8100, planner 8101, MQTT EMQX 1884, MQTT WebSocket 8085, dan dashboard EMQX 18084. PostgreSQL serta Redis dapat diakses melalui jaringan Compose.
- EMQX 5.3.0, PostgreSQL, Redis, dan FastAPI mencapai status healthy. Publish/subscribe MQTT QoS 1 di port 1884 lulus, WebSocket di port 8085 memberi HTTP 101 dengan subprotokol MQTT, dan dashboard memberi HTTP 200. PostgreSQL menjawab query pada `smart_parking` dan Redis memberi `PONG`.
- FastAPI memberi `SUCCESS` saat ramp tersedia dan `NO_ROUTE` saat ramp diblokir. Build aset Vite lulus.

## 2026-12-12 · Persiapan eksekusi coding

- Menambahkan `Makefile` di root untuk startup, migrasi, seed topologi demo, build aset, tes, dan pemeriksaan HTTP. [Panduan pengembangan](../development/README.md) mendokumentasikan pemakaian perintah.
- Menyusun [backlog eksekusi](../development/BACKLOG.md) dengan penanggung jawab, dependensi, entry point, dan kriteria selesai.
- `make check` lulus dua tes routing dan validasi Compose. Dua kali startup dengan dependensi simulasi menghasilkan satu pembuatan `APP_KEY` dan menjalankan pemeriksaan kedua URL.
- `make smoke` terhadap layanan lokal belum lulus karena koneksi ke port 8000 gagal dari sesi ini. Startup `make dev`, tes Laravel dan integrasi PostgreSQL masih perlu dibuktikan pada checkout ini.

## 2026-12-12 · Inisialisasi memori agent

- Memetakan checkout utama dan prototipe, rute API dan web, planner, ingest sensor, topologi, serta konfigurasi Compose.
- Menambahkan panduan root, status bersama, dan memo untuk enam peran. Catatan prototipe tetap menjadi referensi desain dan riwayat sebelumnya.
- Seluruh 49 tautan lokal di 10 dokumen baru ditemukan.
- `(cd algorithm && PYTHONDONTWRITEBYTECODE=1 python3 -m unittest tests/test_routing.py)` lulus 2 tes.
- `docker compose config --quiet` lulus validasi konfigurasi.
- Startup layanan, migrasi PostgreSQL dan alur HTTP/MQTT/Reverb belum diuji dalam inisialisasi ini.

## Entri berikutnya

Gunakan judul tanggal dan ringkasan tugas. Catat peran atau komponen yang terlibat, keputusan dan perubahan kontrak, perintah pengujian beserta hasil, serta pekerjaan tersisa atau hambatan yang dapat ditindaklanjuti.

## Dokumentasi pengguna dan hardware

README dan indeks dokumentasi mengarahkan pembaca ke use case, diagram alur,
kontrak MQTT/API, ERD dan rancangan hardware. Diagram software mengikuti
kode branch utama dan ERD ditelusuri ke foreign key migrasi. Peta GPIO adalah
referensi empat DevKit untuk perangkat fisik. Sketch GitHub saat ini hanya
menguji satu ultrasonik. Dokumentasi ini tidak mengubah firmware atau aplikasi.

## Audit diagram dan topologi IoT

Pemeriksaan lokal mencakup render Mermaid untuk 16 diagram dan 100 tautan relatif di README serta panduan pengguna. Graf fasilitas ditelusuri ke RealTwoFloorGarageSeeder. Registrasi 16 ultrasonik masih perlu diselaraskan dengan 20 unit fisik. Penerimaan perintah LED dan pengujian firmware pada perangkat tetap terbuka.
