# Smart Parking

Sistem Smart Parking berbasis Laravel, FastAPI A*/Dijkstra, PostgreSQL, Redis, EMQX MQTT, Reverb, Nginx, dan Docker Compose.

Laravel merupakan sumber data utama untuk topologi, sensor, sesi, dan revisi rute. FastAPI hanya menghitung pemilihan slot dan rute dari snapshot yang dikirim Laravel.

## Prasyarat

- Docker Engine dan Docker Compose v2
- GNU Make untuk Linux/macOS/WSL (opsional; Windows dapat memakai file `.bat`)
- Git

Tidak diperlukan PHP, Python, Node.js, PostgreSQL, atau MQTT broker di host untuk menjalankan layanan Docker.

Port PostgreSQL development menggunakan `5433` secara default agar tidak berbenturan dengan proyek lain yang menggunakan `5432`. Ubah `POSTGRES_PORT` bila diperlukan.

## Menjalankan development

```sh
git clone https://github.com/beldita/Tugas-Akhir-SmartParking-V-1.0.git
cd Tugas-Akhir-SmartParking-V-1.0
docker compose run --rm laravel composer install --no-interaction
make dev
make seed
```

Buka:

- Driver: `http://localhost:8000`
- Operator: `http://localhost:8000/login`
- Dashboard operator: `http://localhost:8000/operator` (setelah login)
- FastAPI docs: `http://localhost:8001/docs`
- EMQX dashboard: `http://localhost:18083`

`make dev` otomatis membuat `backend/laravel/.env` bila belum ada, membuat `APP_KEY`, dan menjalankan migration. Jalankan `make seed` sekali untuk menambahkan akun operator demo serta topologi dua lantai. Akun development: `test@example.com` / `password`.

## Kontrol layanan dengan Makefile

| Perintah | Fungsi |
| --- | --- |
| `make dev` | Jalankan stack development dan build image bila diperlukan. |
| `make dev-down` | Hentikan stack development. |
| `make dev-status` | Lihat status container development. |
| `make dev-logs SERVICE=laravel` | Pantau log development. |
| `make build` | Build seluruh image development. |
| `make start` | Build dan jalankan seluruh service di background. |
| `make stop` | Hentikan stack development. Volume database tetap ada. |
| `make restart SERVICE=laravel` | Restart service tertentu. |
| `make status` | Lihat status container. |
| `make logs SERVICE=mqtt-consumer` | Pantau log service. |
| `make migrate` | Jalankan Laravel migration. |
| `make seed` | Isi topologi demo dua lantai. |
| `make test` | Jalankan test Laravel. |
| `make lint` | Jalankan Laravel Pint check. |
| `make prod-up` | Jalankan Compose pre-production. |
| `make prod-down` | Hentikan Compose pre-production. |

Contoh:

```sh
make status
make logs SERVICE=algorithm
make restart SERVICE=reverb
```

## Kontrol Windows

Jalankan dari Command Prompt atau PowerShell:

```bat
smart-parking.bat start
smart-parking.bat status
smart-parking.bat logs laravel
smart-parking.bat restart mqtt-consumer
smart-parking.bat migrate
smart-parking.bat seed
```

## Telemetry simulator

Simulator mengirim obstacle demo ke EMQX:

```sh
docker compose exec algorithm python simulator_mqtt.py
```

Format topik MQTT:

```text
smart-parking/{site}/sensors/{sensorCode}/telemetry
```

Payload minimum:

```json
{
  "event_id": "UUID",
  "sensor_code": "OBS-L1-J1",
  "status": "BLOCKED",
  "blocked_edge_codes": ["J1-RAMP"],
  "observed_at": "2026-11-08T00:00:00Z"
}
```

## Pre-production lokal

Pre-production lokal memakai image yang dibuild dari source tanpa bind mount. Jalur ini tidak memerlukan registry GHCR sehingga cocok untuk demo, perpindahan perangkat, dan validasi sebelum deploy.

```sh
cp .env.preproduction.example .env.preproduction
# Ganti seluruh CHANGE_ME dan APP_KEY.
make preprod-up
```

Pre-production tersedia di `http://localhost:8000`; EMQX di `http://localhost:18083`. Hentikan dengan `make preprod-down`.

## Production deployment

`make prod-up` **hanya menarik image immutable dari GHCR**. Error `ghcr.io ... not found` berarti workflow `Publish Production Images` belum pernah berhasil berjalan atau package GHCR belum public/Anda belum login.

```sh
docker login ghcr.io
cp .env.production.example .env.production
# Ganti domain, email ACME, seluruh secret, APP_KEY, dan image tag rilis.
make prod-up
```

Production memakai Caddy untuk HTTPS otomatis. DNS `APP_DOMAIN` harus mengarah ke server sebelum menjalankan stack. Jangan commit `.env.production`.

Backup PostgreSQL dan data EMQX:

```sh
set -a
. ./.env.production
set +a
make backup
```

Backup disimpan pada `backups/`. Atur cron atau scheduler host untuk menjalankan perintah tersebut secara rutin.

## Pengujian E2E

Perintah berikut menghapus dan membuat ulang database, sehingga hanya boleh dipakai di CI atau database disposable:

```sh
CONFIRM_E2E=1 SMART_PARKING_E2E=1 sh scripts/verify-smart-parking.sh
```

Lihat [runbook operasional](docs/RUNBOOK.md) untuk detail troubleshooting dan batas arsitektur.
