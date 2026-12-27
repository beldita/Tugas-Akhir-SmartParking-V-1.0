#!/usr/bin/env bash
set -Eeuo pipefail

# Smart Parking IoT - Linux CLI Helper (Docker & Podman Compatible)
# Versi Linux dari smart-parking.bat
# Tip: set CONTAINER_ENGINE=podman atau CONTAINER_ENGINE=docker untuk memaksa runtime tertentu.

SCRIPT_ROOT="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
cd "$SCRIPT_ROOT"

ENGINE_BIN=""
IS_PODMAN=false
IS_ROOTLESS_PODMAN=false
SELINUX_ENFORCING=false
COMPOSE_CMD=()
COMPOSE_FILES=()
TMP_FILES=()

cleanup() {
    for f in "${TMP_FILES[@]:-}"; do
        [[ -n "$f" && -f "$f" ]] && rm -f "$f" || true
    done
}
trap cleanup EXIT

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

detect_container_runtime() {
    local requested="${CONTAINER_ENGINE:-auto}"

    if [[ "$requested" == "docker" ]]; then
        ENGINE_BIN="docker"
    elif [[ "$requested" == "podman" ]]; then
        ENGINE_BIN="podman"
    else
        if command -v docker >/dev/null 2>&1 && docker info >/dev/null 2>&1; then
            ENGINE_BIN="docker"
        elif command -v podman >/dev/null 2>&1 && podman info >/dev/null 2>&1; then
            ENGINE_BIN="podman"
        elif command -v docker >/dev/null 2>&1; then
            ENGINE_BIN="docker"
        elif command -v podman >/dev/null 2>&1; then
            ENGINE_BIN="podman"
        else
            echo "[ERROR] Docker maupun Podman tidak ditemukan." >&2
            exit 1
        fi
    fi

    if [[ "$ENGINE_BIN" == "podman" ]] || "$ENGINE_BIN" --version 2>&1 | grep -qi "podman"; then
        IS_PODMAN=true
        local rootless_flag=""
        if command -v podman >/dev/null 2>&1; then
            rootless_flag=$(podman info --format '{{.Host.Security.Rootless}}' 2>/dev/null || true)
        fi
        if [[ "$rootless_flag" == "true" ]] || { [[ -z "$rootless_flag" ]] && [[ "$(id -u)" -ne 0 ]]; }; then
            IS_ROOTLESS_PODMAN=true
        fi
    fi

    if command -v getenforce >/dev/null 2>&1 && [[ "$(getenforce 2>/dev/null || true)" == "Enforcing" ]]; then
        SELINUX_ENFORCING=true
    fi

    if [[ "$ENGINE_BIN" == "podman" ]]; then
        if podman compose version >/dev/null 2>&1; then
            COMPOSE_CMD=(podman compose)
        elif command -v podman-compose >/dev/null 2>&1; then
            COMPOSE_CMD=(podman-compose)
        else
            echo "[ERROR] 'podman compose' maupun 'podman-compose' tidak ditemukan." >&2
            exit 1
        fi
    else
        if docker compose version >/dev/null 2>&1; then
            COMPOSE_CMD=(docker compose)
        elif [[ "$IS_PODMAN" == "true" ]] && command -v podman-compose >/dev/null 2>&1; then
            COMPOSE_CMD=(podman-compose)
        else
            echo "[ERROR] Docker Compose v2 ('docker compose') tidak ditemukan." >&2
            exit 1
        fi
    fi

    COMPOSE_FILES=(-f "$SCRIPT_ROOT/docker-compose.yml")
    if [[ "$IS_PODMAN" == "true" && "$SELINUX_ENFORCING" == "true" ]]; then
        local override_file
        override_file="$(mktemp --suffix=.yml)"
        TMP_FILES+=("$override_file")
        cat > "$override_file" <<'EOF'
services:
  laravel:
    security_opt:
      - label=disable
  nginx:
    security_opt:
      - label=disable
  algorithm:
    security_opt:
      - label=disable
  queue-worker:
    security_opt:
      - label=disable
EOF
        COMPOSE_FILES+=(-f "$override_file")
    fi
}

compose_exec() {
    "${COMPOSE_CMD[@]}" "${COMPOSE_FILES[@]}" "$@"
}

WEB_PORT=$(read_dotenv_value "$SCRIPT_ROOT/.env" "PARKING_WEB_PORT" "8100")
PLANNER_PORT=$(read_dotenv_value "$SCRIPT_ROOT/.env" "PARKING_PLANNER_PORT" "8101")
PG_USER=$(read_dotenv_value "$SCRIPT_ROOT/.env" "POSTGRES_USER" "root")
PG_DB=$(read_dotenv_value "$SCRIPT_ROOT/.env" "POSTGRES_DB" "smart_parking")

show_help() {
    cat <<EOF
========================================================
  SMART PARKING IOT - LINUX CLI HELPER (Docker & Podman)
========================================================
Penggunaan: ./smart-parking.sh <perintah> [argumen]
Opsional:   CONTAINER_ENGINE=podman ./smart-parking.sh <perintah>

  setup               Jalankan setup awal penuh (setup-smart-parking.sh)
  start               Build & nyalakan semua container
  up                  Nyalakan container tanpa rebuild
  stop                Matikan semua container
  restart [service]   Restart semua atau satu service (mis. laravel)
  status              Lihat status container
  logs [service]      Lihat log container (Ctrl+C untuk keluar)
  migrate             Jalankan migrasi database Laravel
  seed / seed-garage  Isi topologi 2 lantai (L1 A-H, L2 I-P, 32 sensor)
  seed-demo           Isi topologi demo lama
  assets              Build aset frontend Vite (npm lokal / container node)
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
        detect_container_runtime
        compose_exec up -d --build "$@"
        ;;
    up)
        detect_container_runtime
        compose_exec up -d "$@"
        ;;
    stop)
        detect_container_runtime
        compose_exec down "$@"
        ;;
    restart)
        detect_container_runtime
        compose_exec restart "$@"
        # If laravel was restarted without nginx, also restart nginx so it re-resolves laravel's container IP
        if [[ $# -gt 0 ]] && [[ " $* " == *" laravel "* ]] && [[ " $* " != *" nginx "* ]]; then
            compose_exec restart nginx
        fi
        ;;
    status)
        detect_container_runtime
        compose_exec ps "$@"
        ;;
    logs)
        detect_container_runtime
        compose_exec logs --tail=150 -f "$@"
        ;;
    migrate)
        detect_container_runtime
        compose_exec exec -T laravel php artisan migrate --force
        ;;
    seed|seed-garage)
        detect_container_runtime
        compose_exec exec -T laravel php artisan db:seed --class=RealTwoFloorGarageSeeder --force
        ;;
    seed-demo)
        detect_container_runtime
        compose_exec exec -T laravel php artisan db:seed --class=SmartParkingTopologySeeder --force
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
            detect_container_runtime
            VOL_SUFFIX=""
            if [[ "$IS_PODMAN" == "true" && "$SELINUX_ENFORCING" == "true" ]]; then
                VOL_SUFFIX=":Z"
            fi
            RUN_USER_ARGS=()
            if [[ "$IS_ROOTLESS_PODMAN" == "false" ]]; then
                RUN_USER_ARGS=(-u "$(id -u):$(id -g)")
            fi
            "$ENGINE_BIN" run --rm "${RUN_USER_ARGS[@]}" -e HOME=/tmp \
                -v "${SCRIPT_ROOT}/backend/laravel:/app${VOL_SUFFIX}" -w /app docker.io/library/node:20-alpine \
                sh -c "if [ -f package-lock.json ]; then npm ci; else npm install --no-package-lock; fi && npm run build"
        fi
        ;;
    test)
        detect_container_runtime
        compose_exec exec -T laravel composer test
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
        detect_container_runtime
        mkdir -p "$SCRIPT_ROOT/backups"
        ts="$(date +%Y%m%d_%H%M%S)"
        backup_file="$SCRIPT_ROOT/backups/smart_parking_${ts}.sql"
        compose_exec exec -T postgres pg_dump -U "$PG_USER" "$PG_DB" > "$backup_file"
        echo "Backup tersimpan di ${backup_file}"
        ;;
    *)
        echo "[ERROR] Perintah tidak dikenal: ${CMD}" >&2
        echo "" >&2
        show_help >&2
        exit 1
        ;;
esac
