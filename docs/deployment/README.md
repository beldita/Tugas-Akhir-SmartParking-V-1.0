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
- Pasang *reverse proxy* HTTPS (Caddy / Nginx / Cloudflare) di depan port web dan WSS untuk MQTT WebSocket.
