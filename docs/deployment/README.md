# Panduan Deployment, Maintenance & Scale-Up (DevOps)

Dokumen ini menjelaskan cara memindahkan, menjalankan, memelihara, melakukan *backup/restore*, serta melakukan *scale-up* sistem **Smart Parking IoT** di komputer atau server baru.

## 1. Deployment Cepat di Komputer / Server Baru

Prasyarat: **Docker + Compose**, **GNU Make**, **Node.js/npm**, **Python 3**, dan **curl**.

```sh
git clone <repo-url>
cd Tugas-Akhir-SmartParking-V-1.0

cp .env.example .env
# Sesuaikan POSTGRES_PASSWORD, PARKING_TELEMETRY_TOKEN, dan PARKING_UID/PARKING_GID (`id -u`/`id -g`)

make deploy
```

`make deploy` otomatis:
1. Menyalakan seluruh layanan Docker (PostgreSQL, Redis, EMQX, Laravel, Nginx, FastAPI, MQTT Subscriber, **Queue Worker**).
2. Memasang dependensi Composer, membuat `APP_KEY`, menjalankan seluruh migrasi PostgreSQL, dan membangun aset Vite.
3. Mengisi topologi 2 lantai (`L1 A–H`, `L2 I–P`, 32 sensor) via `RealTwoFloorGarageSeeder`.
4. Menjalankan `make smoke` untuk memastikan web dan planner aktif.

### Setup Cepat di Windows (Laptop Lain)

Prasyarat minimal: **Docker Desktop** (Node.js/npm opsional — otomatis fallback ke container `node:20-alpine` bila tidak terpasang).

```bat
git clone <repo-url>
cd Tugas-Akhir-SmartParking-V-1.0
setup-smart-parking.bat
```

Atau cukup klik dua kali `setup-smart-parking.bat` di File Explorer. Skrip otomatis menyalin `.env`, membangun container (termasuk `queue-worker`), memasang dependensi Composer, membuat `APP_KEY`, menjalankan migrasi + `RealTwoFloorGarageSeeder` (jika database slot masih kosong), membangun aset Vite, dan melakukan smoke test.

Untuk operasional harian di Windows (pengganti `Makefile`), gunakan `smart-parking.bat`:

```bat
smart-parking.bat start       :: nyalakan container (build)
smart-parking.bat up          :: nyalakan container tanpa rebuild
smart-parking.bat stop        :: matikan container
smart-parking.bat status      :: cek status container
smart-parking.bat logs        :: lihat log container
smart-parking.bat smoke       :: cek Web (:8100) & Planner (:8101)
smart-parking.bat seed-garage :: isi ulang topologi 2 lantai
smart-parking.bat assets      :: build aset Vite
smart-parking.bat backup-db   :: backup PostgreSQL ke backups\
```

### Setup Cepat di Linux (Docker & Podman)

Prasyarat minimal: **Docker + Compose v2** atau **Podman + `podman compose` / `podman-compose`** (Node.js/npm opsional — otomatis fallback ke container `docker.io/library/node:20-alpine`).

```sh
git clone <repo-url>
cd Tugas-Akhir-SmartParking-V-1.0
./setup-smart-parking.sh
```

Jika memakai **Podman** di RHEL/Rocky/Alma/Fedora/CentOS dan `podman compose` belum memiliki provider, pasang `docker-compose` v2 + aktifkan socket Podman (direkomendasikan):

```sh
systemctl enable --now podman.socket
mkdir -p /usr/local/lib/docker/cli-plugins
curl -SL https://github.com/docker/compose/releases/latest/download/docker-compose-linux-$(uname -m) \
  -o /usr/local/lib/docker/cli-plugins/docker-compose
chmod +x /usr/local/lib/docker/cli-plugins/docker-compose
```

Skrip otomatis mendeteksi Docker atau Podman (bisa dipaksa via `CONTAINER_ENGINE=podman` atau `CONTAINER_ENGINE=docker`), menyesuaikan `PARKING_UID`/`PARKING_GID` (termasuk Podman rootless dan SELinux Enforcing), menjaga izin baca `backend/laravel/.env` (`644`) serta izin tulis `storage/` dan `bootstrap/cache/` untuk worker `php-fpm`, dan membuat akun operator default (`operator@smartparking.local` / `password123`) bila tabel `users` masih kosong.

Untuk operasional harian di Linux, tersedia CLI helper `./smart-parking.sh` (ekuivalen `smart-parking.bat`):

```sh
./smart-parking.sh status
./smart-parking.sh logs
./smart-parking.sh smoke
./smart-parking.sh backup-db
```

Bila mengakses lewat IP LAN server dan `firewalld` aktif, buka port web (dan MQTT bila perlu):

```sh
firewall-cmd --permanent --add-port=8100/tcp
firewall-cmd --reload
```

## 2. Scale-Up (Beban Tinggi)

- **Queue Worker (pemroses reroute & antrean `parking`)**:
  ```sh
  docker compose up -d --scale queue-worker=3
  ```
- **FastAPI Planner (`algorithm`)**: bersifat *stateless* (tanpa akses DB langsung) sehingga aman dijalankan di balik *load balancer* atau beberapa replika.
- **Database & Cache**: semua sesi & parameter global disimpan di PostgreSQL, sedangkan geometri denah di-cache di Redis.

## 3. Maintenance, Backup & Replacement Server

- **Aktifkan Mode Maintenance** (tanpa SSH/restart):
  Buka `/operator/settings` → centang **Aktifkan Mode Maintenance**. Pengunjung publik otomatis menerima `HTTP 503`, sementara panel operator & ingest sensor tetap aktif.
- **Cek Kesehatan Layanan**:
  - `make status` dan `make logs`
  - Web UI: `/preview` (**System Check**) dan `/operator/sensors-health` (**Sensor Health Check**).
- **Backup Database PostgreSQL**:
  ```sh
  make backup-db
  # File tersimpan di backups/smart_parking_YYYYMMDD_HHMMSS.sql
  ```
- **Restore ke Server Baru**:
  ```sh
  make up
  make restore-db FILE=backups/smart_parking_YYYYMMDD_HHMMSS.sql
  make migrate
  make smoke
  ```
- **Penggantian Broker MQTT / Endpoint Device**:
  Buka `/operator/mqtt` untuk mengubah host/port broker, `site`, prefix topik, dan menguji koneksi TCP tanpa mengubah kode.

## 4. Checklist Keamanan Produksi

- Gunakan nilai acak kuat untuk `POSTGRES_PASSWORD` dan `PARKING_TELEMETRY_TOKEN` di `.env` (jangan pernah di-commit).
- Set `APP_ENV=production` dan `APP_DEBUG=false` di `backend/laravel/.env`.
- Nonaktifkan panel uji sensor manual melalui `/operator/settings`.
- Pasang *reverse proxy* HTTPS (Caddy / Nginx / Cloudflare / Pangolin) di depan port web dan WSS untuk MQTT WebSocket.

## 5. Tunneling HTTPS lewat Pangolin

### Port yang Perlu Di-tunnel

| Port | Protokol | Wajib? | Keterangan |
| --- | --- | --- | --- |
| `8100` | HTTP Resource | **Wajib** | Nginx + Laravel — melayani seluruh halaman (`/`, `/preview`, `/operator`) dan seluruh `/api/*`. Target: `http://127.0.0.1:8100` (jika Newt di server yang sama) atau `http://<IP-LAN-SERVER>:8100`. |
| `8101` | — | **Tidak** | FastAPI Algorithm — dipanggil internal oleh Laravel via `http://algorithm:8001`. |
| `5432` / `6379` | — | **Tidak** | PostgreSQL & Redis — khusus jaringan internal container. |
| `8085` | — | **Tidak** | MQTT WebSocket — tidak dipakai langsung oleh browser (web memakai API via port `8100`). |
| `1884` | Raw TCP Resource | Opsional | Hanya jika perangkat IoT/ESP32 berada di luar LAN server dan harus publish MQTT lewat internet. |
| `18084` | HTTP Resource | Opsional | EMQX Dashboard — hanya bila perlu diakses dari luar; lindungi dengan Pangolin Auth/SSO dan ganti password default EMQX. |

### Pengaturan yang Diperlukan

1. **Trust Proxies di Laravel**: sudah diaktifkan di `backend/laravel/bootstrap/app.php` (`$middleware->trustProxies(at: '*')`) agar header `X-Forwarded-Proto` / `X-Forwarded-Host` dari Pangolin terbaca dengan benar (mencegah *Mixed Content* `http://` dan error CSRF `419`).
2. **Konfigurasi `backend/laravel/.env`**:
   ```env
   APP_URL=https://parking.domain-anda.com
   APP_ENV=production
   APP_DEBUG=false
   SESSION_SECURE_COOKIE=true
   ```
   Setelah mengubah `.env`, bersihkan cache konfigurasi Laravel:
   ```sh
   podman compose exec -T laravel php artisan optimize:clear
   # atau: docker compose exec -T laravel php artisan optimize:clear
   ```
   *(Menjalankan ulang `./setup-smart-parking.sh` tidak akan menimpa `APP_URL` kustom yang sudah diatur.)*
3. **Konfigurasi Resource di Pangolin**:
   - Buat **HTTP Resource** untuk domain Anda (mis. `parking.domain-anda.com`) ke target `http://127.0.0.1:8100`.
   - **Matikan Pangolin Auth/SSO** pada domain utama agar halaman pengemudi (`/`) dan API publik tetap dapat diakses secara anonim (panel `/operator` sudah memiliki autentikasi sendiri).
4. **Hardening opsional (khusus Pangolin lokal)**:
   Jika seluruh akses luar sudah melalui Pangolin (Newt di host yang sama), Anda dapat menyetel `PARKING_WEB_BIND=127.0.0.1` di `.env` root dan menutup port `8100` di `firewalld`, lalu jalankan ulang container Nginx (`./smart-parking.sh up`).
