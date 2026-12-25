#!/usr/bin/env bash
set -Eeuo pipefail

# Smart Parking IoT - Linux CLI Helper
# Versi Linux dari smart-parking.bat

SCRIPT_ROOT="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
cd "$SCRIPT_ROOT"

read_dotenv_value() {
    local file_path=$1
    local key=$2
    local default_val=$3
    local val=""

    if [[ -f "$file_path" ]]; then
        val=$(awk -v k="$key" '
            /^[[:space:]]*#/ { next }
            {
                if ($0 ~ "^[[:space:]]*" k "[[:space:]]*=") {
                    sub("^[[:space:]]*" k "[[:space:]]*=[[:space:]]*", "", $0)
                    sub(/[[:space:]]*\r?$/, "", $0)
                    print $0
                    exit
                }
            }
        ' "$file_path")
        val="${val#\"}"
        val="${val%\"}"
        val="${val#\'}"
        val="${val%\'}"
    fi

    if [[ -n "$val" ]]; then
        printf '%s' "$val"
    else
        printf '%s' "$default_val"
    fi
}

WEB_PORT=$(read_dotenv_value "$SCRIPT_ROOT/.env" "PARKING_WEB_PORT" "8100")
PLANNER_PORT=$(read_dotenv_value "$SCRIPT_ROOT/.env" "PARKING_PLANNER_PORT" "8101")
PG_USER=$(read_dotenv_value "$SCRIPT_ROOT/.env" "POSTGRES_USER" "root")
PG_DB=$(read_dotenv_value "$SCRIPT_ROOT/.env" "POSTGRES_DB" "smart_parking")

show_help() {
    cat <<EOF
========================================================
  SMART PARKING IOT - LINUX CLI HELPER
========================================================
Penggunaan: ./smart-parking.sh <perintah> [argumen]

  setup               Jalankan setup awal penuh (setup-smart-parking.sh)
  start               Build & nyalakan semua container Docker
  up                  Nyalakan container Docker tanpa rebuild
  stop                Matikan semua container Docker
  restart [service]   Restart semua atau satu service (mis. laravel)
  status              Lihat status container Docker
  logs [service]      Lihat log container (Ctrl+C untuk keluar)
  migrate             Jalankan migrasi database Laravel
  seed / seed-garage  Isi topologi 2 lantai (L1 A-H, L2 I-P, 32 sensor)
  seed-demo           Isi topologi demo lama
  assets              Build aset frontend Vite (npm lokal / Docker node)
  test                Jalankan unit/feature test Laravel
  smoke               Cek kesehatan Web (:${WEB_PORT}) & Planner (:${PLANNER_PORT})
  backup-db           Backup database PostgreSQL ke folder backups/

Web default: http://localhost:${WEB_PORT}/  (Operator: /operator, Preview: /preview)
========================================================
EOF
}

http_check() {
    local url=$1
    if command -v curl >/dev/null 2>&1; then
        curl -sS -o /dev/null -w "%{http_code}" --max-time 10 "$url"
    elif command -v python3 >/dev/null 2>&1; then
        python3 -c "import urllib.request; r = urllib.request.urlopen('$url', timeout=10); print(r.status)"
    else
        return 1
    fi
}

CMD="${1:-help}"
shift || true

case "$CMD" in
    help|-h|--help)
        show_help
        ;;
    setup)
        exec "$SCRIPT_ROOT/setup-smart-parking.sh" "$@"
        ;;
    start)
        docker compose up -d --build "$@"
        ;;
    up)
        docker compose up -d "$@"
        ;;
    stop)
        docker compose down "$@"
        ;;
    restart)
        docker compose restart "$@"
        ;;
    status)
        docker compose ps "$@"
        ;;
    logs)
        docker compose logs --tail=150 -f "$@"
        ;;
    migrate)
        docker compose exec -T laravel php artisan migrate --force
        ;;
    seed|seed-garage)
        docker compose exec -T laravel php artisan db:seed --class=RealTwoFloorGarageSeeder --force
        ;;
    seed-demo)
        docker compose exec -T laravel php artisan db:seed --class=SmartParkingTopologySeeder --force
        ;;
    assets)
        if command -v npm >/dev/null 2>&1; then
            (
                cd "$SCRIPT_ROOT/backend/laravel"
                if [[ -f package-lock.json ]]; then
                    npm ci
                else
                    npm install --no-package-lock
                fi
                npm run build
            )
        else
            docker run --rm -u "$(id -u):$(id -g)" -e HOME=/tmp \
                -v "$SCRIPT_ROOT/backend/laravel:/app" -w /app node:20-alpine \
                sh -c "if [ -f package-lock.json ]; then npm ci; else npm install --no-package-lock; fi && npm run build"
        fi
        ;;
    test)
        docker compose exec -T laravel composer test
        ;;
    smoke)
        if status=$(http_check "http://localhost:${WEB_PORT}/" 2>/dev/null) && [[ "$status" =~ ^[23] ]]; then
            echo "Web Laravel OK (HTTP ${status}): http://localhost:${WEB_PORT}/"
        else
            echo "Web Laravel GAGAL di http://localhost:${WEB_PORT}/" >&2
            exit 1
        fi
        if status=$(http_check "http://localhost:${PLANNER_PORT}/health" 2>/dev/null) && [[ "$status" =~ ^[23] ]]; then
            echo "Algorithm FastAPI OK (HTTP ${status}): http://localhost:${PLANNER_PORT}/health"
        else
            echo "Algorithm FastAPI GAGAL di http://localhost:${PLANNER_PORT}/health" >&2
            exit 1
        fi
        ;;
    backup-db)
        mkdir -p "$SCRIPT_ROOT/backups"
        ts="$(date +%Y%m%d_%H%M%S)"
        backup_file="$SCRIPT_ROOT/backups/smart_parking_${ts}.sql"
        docker compose exec -T postgres pg_dump -U "$PG_USER" "$PG_DB" > "$backup_file"
        echo "Backup tersimpan di ${backup_file}"
        ;;
    *)
        echo "[ERROR] Perintah tidak dikenal: ${CMD}" >&2
        echo "" >&2
        show_help >&2
        exit 1
        ;;
esac
