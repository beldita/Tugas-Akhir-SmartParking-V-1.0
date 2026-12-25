#!/usr/bin/env bash
set -Eeuo pipefail

# Smart Parking IoT - Linux One-Click Setup
# Versi Linux dari setup-smart-parking.bat

SCRIPT_ROOT="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd -P)"
cd "$SCRIPT_ROOT"

# Warna ANSI (dinonaktifkan jika bukan TTY atau NO_COLOR diset)
if [[ -t 1 && -z "${NO_COLOR:-}" ]]; then
    C_RESET=$'\033[0m'
    C_CYAN=$'\033[0;36m'
    C_DARK_CYAN=$'\033[0;36m'
    C_GREEN=$'\033[0;32m'
    C_DARK_GREEN=$'\033[0;32m'
    C_YELLOW=$'\033[1;33m'
    C_RED=$'\033[0;31m'
    C_GRAY=$'\033[0;90m'
else
    C_RESET=""
    C_CYAN=""
    C_DARK_CYAN=""
    C_GREEN=""
    C_DARK_GREEN=""
    C_YELLOW=""
    C_RED=""
    C_GRAY=""
fi

TOTAL_STEPS=11
SETUP_START_TS=$(date +%s)
CURRENT_BG_PID=""
TMP_FILES=()

cleanup() {
    if [[ -n "$CURRENT_BG_PID" ]] && kill -0 "$CURRENT_BG_PID" 2>/dev/null; then
        kill "$CURRENT_BG_PID" 2>/dev/null || true
    fi
    for f in "${TMP_FILES[@]:-}"; do
        [[ -n "$f" && -f "$f" ]] && rm -f "$f" || true
    done
}

on_error() {
    local exit_code=$?
    local line_no=${1:-"?"}
    echo ""
    echo "${C_RED}========================================================${C_RESET}"
    echo "${C_RED}[!] CRITICAL FAILURE (exit code: ${exit_code}, baris: ${line_no})${C_RESET}"
    echo "${C_RED}========================================================${C_RESET}"
    echo "Terjadi kegagalan pada proses setup."
    exit "$exit_code"
}

trap cleanup EXIT
trap 'on_error $LINENO' ERR
trap 'echo ""; echo "${C_YELLOW}[!] Setup dibatalkan oleh pengguna.${C_RESET}"; exit 130' INT TERM

format_elapsed() {
    local total_sec=$1
    if (( total_sec >= 60 )); then
        printf "%dm %02dd" $(( total_sec / 60 )) $(( total_sec % 60 ))
    else
        printf "%dd" "$total_sec"
    fi
}

show_step_progress() {
    local step=$1
    local title=$2
    local pct=$(( (step - 1) * 100 / TOTAL_STEPS ))
    local filled=$(( pct / 5 ))
    local empty=$(( 20 - filled ))
    local bar=""
    local i
    for (( i = 0; i < filled; i++ )); do bar+="#"; done
    for (( i = 0; i < empty; i++ )); do bar+="-"; done
    printf "%s[%s] %3d%% | [%d/%d] %s%s\n" "$C_YELLOW" "$bar" "$pct" "$step" "$TOTAL_STEPS" "$title" "$C_RESET"
}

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
        # Hapus tanda kutip pembungkus jika ada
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

# Set atau ganti nilai KEY=VALUE pada file .env secara aman (tanpa masalah karakter khusus)
set_dotenv_key() {
    local file_path=$1
    local key=$2
    local value=$3
    local match_commented=${4:-false}
    local tmp_file
    tmp_file="$(mktemp)"
    TMP_FILES+=("$tmp_file")

    awk -v k="$key" -v v="$value" -v mc="$match_commented" '
        BEGIN { updated = 0 }
        {
            line = $0
            sub(/\r$/, "", line)
            if (!updated && (line ~ "^" k "=" || (mc == "true" && line ~ "^#?[[:space:]]*" k "="))) {
                print k "=" v
                updated = 1
            } else {
                print line
            }
        }
        END {
            if (!updated) {
                print k "=" v
            }
        }
    ' "$file_path" > "$tmp_file"

    mv "$tmp_file" "$file_path"
}

# Jalankan perintah dengan output live + indikator heartbeat tiap 10 detik
run_tracked() {
    local label=$1
    shift
    local heartbeat_sec=10
    local log_file
    log_file="$(mktemp)"
    TMP_FILES+=("$log_file")

    local start_ts
    start_ts=$(date +%s)
    local last_activity=$start_ts
    local offset=0

    "$@" >"$log_file" 2>&1 &
    local pid=$!
    CURRENT_BG_PID="$pid"

    while kill -0 "$pid" 2>/dev/null; do
        sleep 0.4
        local size
        size=$(wc -c < "$log_file" | tr -d '[:space:]')
        if (( size > offset )); then
            tail -c +$(( offset + 1 )) "$log_file" 2>/dev/null || true
            offset=$size
            last_activity=$(date +%s)
        fi

        local now
        now=$(date +%s)
        if (( now - last_activity >= heartbeat_sec )); then
            local elapsed_str
            elapsed_str=$(format_elapsed $(( now - start_ts )))
            printf "%s   ... [%s] masih berjalan (%s, PID %d) - tidak stuck, sedang memproses...%s\n" \
                "$C_DARK_CYAN" "$label" "$elapsed_str" "$pid" "$C_RESET"
            last_activity=$now
        fi
    done

    local exit_code=0
    wait "$pid" || exit_code=$?
    CURRENT_BG_PID=""

    local size
    size=$(wc -c < "$log_file" | tr -d '[:space:]')
    if (( size > offset )); then
        tail -c +$(( offset + 1 )) "$log_file" 2>/dev/null || true
    fi
    rm -f "$log_file"

    local end_ts
    end_ts=$(date +%s)
    local elapsed_str
    elapsed_str=$(format_elapsed $(( end_ts - start_ts )))

    if (( exit_code == 0 )); then
        printf "%s- %s selesai dalam %s.%s\n" "$C_DARK_GREEN" "$label" "$elapsed_str" "$C_RESET"
    fi
    return "$exit_code"
}

http_check() {
    local url=$1
    if command -v curl >/dev/null 2>&1; then
        curl -sS -o /dev/null -w "%{http_code}" --max-time 15 "$url"
    elif command -v python3 >/dev/null 2>&1; then
        python3 -c "import urllib.request; r = urllib.request.urlopen('$url', timeout=15); print(r.status)"
    elif command -v wget >/dev/null 2>&1; then
        wget -q --spider --timeout=15 "$url" && echo "200"
    else
        return 1
    fi
}

echo "${C_CYAN}========================================================${C_RESET}"
echo "${C_CYAN}   SMART PARKING IOT - LINUX ONE-CLICK SETUP${C_RESET}"
echo "${C_CYAN}========================================================${C_RESET}"
echo ""

# 1. Cek Docker Engine & Docker Compose
show_step_progress 1 "Memeriksa Docker Engine & Docker Compose..."
if ! command -v docker >/dev/null 2>&1; then
    echo "${C_RED}[ERROR] Perintah 'docker' tidak ditemukan. Silakan pasang Docker Engine terlebih dahulu.${C_RESET}"
    exit 1
fi
if ! docker info >/dev/null 2>&1; then
    echo "${C_RED}[ERROR] Docker daemon belum berjalan atau user belum punya izin akses Docker.${C_RESET}"
    echo "${C_YELLOW}Hint: jalankan 'sudo systemctl start docker' atau tambahkan user ke grup docker ('sudo usermod -aG docker \$USER' lalu login ulang).${C_RESET}"
    exit 1
fi
if ! docker compose version >/dev/null 2>&1; then
    echo "${C_RED}[ERROR] Docker Compose v2 ('docker compose') tidak ditemukan.${C_RESET}"
    exit 1
fi
echo "${C_GREEN}- Docker Engine & Compose OK.${C_RESET}"
echo ""

# 2. Arsitektur Direktori
show_step_progress 2 "Memastikan struktur direktori proyek..."
mkdir -p \
    "$SCRIPT_ROOT/backend" \
    "$SCRIPT_ROOT/algorithm/parking_planner" \
    "$SCRIPT_ROOT/algorithm/worker" \
    "$SCRIPT_ROOT/docker/laravel" \
    "$SCRIPT_ROOT/docker/nginx" \
    "$SCRIPT_ROOT/docker/python"
echo "${C_GREEN}- Direktori siap.${C_RESET}"
echo ""

# 3. Root .env untuk Docker Compose
show_step_progress 3 "Menyiapkan konfigurasi root (.env)..."
ROOT_ENV_PATH="$SCRIPT_ROOT/.env"
ROOT_ENV_EXAMPLE_PATH="$SCRIPT_ROOT/.env.example"

if [[ ! -f "$ROOT_ENV_PATH" ]]; then
    if [[ -f "$ROOT_ENV_EXAMPLE_PATH" ]]; then
        cp "$ROOT_ENV_EXAMPLE_PATH" "$ROOT_ENV_PATH"
        echo "${C_GREEN}- Root .env dibuat dari .env.example.${C_RESET}"
    else
        touch "$ROOT_ENV_PATH"
        echo "${C_GRAY}- .env.example tidak ditemukan, membuat .env baru.${C_RESET}"
    fi
else
    echo "${C_GRAY}- Root .env sudah ada.${C_RESET}"
fi

# Di Linux, sesuaikan PARKING_UID & PARKING_GID dengan pemilik direktori/user saat ini agar bind mount bisa ditulis
HOST_UID="$(id -u)"
HOST_GID="$(id -g)"
set_dotenv_key "$ROOT_ENV_PATH" "PARKING_UID" "$HOST_UID" false
set_dotenv_key "$ROOT_ENV_PATH" "PARKING_GID" "$HOST_GID" false
echo "${C_GREEN}- PARKING_UID=${HOST_UID} dan PARKING_GID=${HOST_GID} disetel sesuai user Linux aktif.${C_RESET}"

PG_USER=$(read_dotenv_value "$ROOT_ENV_PATH" "POSTGRES_USER" "root")
PG_PASS=$(read_dotenv_value "$ROOT_ENV_PATH" "POSTGRES_PASSWORD" "root")
PG_DB=$(read_dotenv_value "$ROOT_ENV_PATH" "POSTGRES_DB" "smart_parking")
WEB_PORT=$(read_dotenv_value "$ROOT_ENV_PATH" "PARKING_WEB_PORT" "8100")
PLANNER_PORT=$(read_dotenv_value "$ROOT_ENV_PATH" "PARKING_PLANNER_PORT" "8101")
MQTT_PORT=$(read_dotenv_value "$ROOT_ENV_PATH" "PARKING_MQTT_PORT" "1884")
MQTT_WS_PORT=$(read_dotenv_value "$ROOT_ENV_PATH" "PARKING_MQTT_WS_PORT" "8085")
EMQX_PORT=$(read_dotenv_value "$ROOT_ENV_PATH" "PARKING_EMQX_DASHBOARD_PORT" "18084")
echo ""

# 4. Konfigurasi Docker Compose (fallback jika file belum ada)
show_step_progress 4 "Menyiapkan konfigurasi Infrastruktur (docker-compose.yml)..."
COMPOSE_PATH="$SCRIPT_ROOT/docker-compose.yml"
if [[ ! -f "$COMPOSE_PATH" ]]; then
    cat > "$COMPOSE_PATH" <<'EOF'
name: smartparking-bela

services:
  # 1. RELATIONAL DATABASE
  postgres:
    image: postgres:15-alpine
    environment:
      POSTGRES_USER: ${POSTGRES_USER:-root}
      POSTGRES_PASSWORD: ${POSTGRES_PASSWORD:-root}
      POSTGRES_DB: ${POSTGRES_DB:-smart_parking}
      TZ: Asia/Jakarta
    volumes:
      - pgdata:/var/lib/postgresql/data
    networks:
      - parking_net
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U ${POSTGRES_USER:-root} -d ${POSTGRES_DB:-smart_parking}"]
      interval: 5s
      timeout: 5s
      retries: 5
    restart: unless-stopped

  # 2. IN-MEMORY CACHE & QUEUE (CRITICAL FOR IOT)
  redis:
    image: redis:7-alpine
    volumes:
      - redisdata:/data
    networks:
      - parking_net
    healthcheck:
      test: ["CMD", "redis-cli", "ping"]
      interval: 5s
      timeout: 3s
      retries: 5
    restart: unless-stopped

  # 3. MQTT BROKER (IOT COMMUNICATION)
  emqx:
    image: emqx/emqx:5.3.0
    environment:
      TZ: Asia/Jakarta
    ports:
      - "${PARKING_MQTT_BIND:-0.0.0.0}:${PARKING_MQTT_PORT:-1884}:1883"
      - "127.0.0.1:${PARKING_MQTT_WS_PORT:-8085}:8083"
      - "127.0.0.1:${PARKING_EMQX_DASHBOARD_PORT:-18084}:18083"
    volumes:
      - emqx_data:/opt/emqx/data
      - emqx_log:/opt/emqx/log
    networks:
      - parking_net
    healthcheck:
      test: ["CMD", "/opt/emqx/bin/emqx", "ctl", "status"]
      interval: 10s
      timeout: 5s
      retries: 5
      start_period: 20s
    restart: unless-stopped

  # 4. BACKEND API (LARAVEL)
  laravel:
    build:
      context: ./docker/laravel
    user: "${PARKING_UID:-1000}:${PARKING_GID:-1000}"
    environment:
      TZ: Asia/Jakarta
      COMPOSER_HOME: /tmp/composer
    volumes:
      - ./backend/laravel:/var/www
    networks:
      - parking_net
    depends_on:
      postgres:
        condition: service_healthy
      redis:
        condition: service_healthy
    restart: unless-stopped

  # 5. WEB SERVER (NGINX)
  nginx:
    image: nginx:alpine
    environment:
      TZ: Asia/Jakarta
    ports:
      - "127.0.0.1:${PARKING_WEB_PORT:-8100}:80"
    volumes:
      - ./backend/laravel:/var/www:ro
      - ./docker/nginx/default.conf:/etc/nginx/conf.d/default.conf:ro
    networks:
      - parking_net
    depends_on:
      - laravel
    restart: unless-stopped

  # 6. AI/ALGORITHM ENGINE (PYTHON)
  algorithm:
    build:
      context: .
      dockerfile: ./docker/python/Dockerfile
    command: ["uvicorn", "parking_planner.main:app", "--host", "0.0.0.0", "--port", "8001", "--reload", "--reload-dir", "/app/parking_planner"]
    environment:
      TZ: Asia/Jakarta
    ports:
      - "127.0.0.1:${PARKING_PLANNER_PORT:-8101}:8001"
    volumes:
      - ./algorithm/parking_planner:/app/parking_planner:ro
    networks:
      - parking_net
    healthcheck:
      test: ["CMD", "python", "-c", "import urllib.request; urllib.request.urlopen('http://localhost:8001/health', timeout=2).close()"]
      interval: 10s
      timeout: 5s
      retries: 5
    restart: unless-stopped

  mqtt-subscriber:
    build:
      context: ./algorithm/worker
    environment:
      PARKING_MQTT_HOST: emqx
      PARKING_MQTT_SITE: ${PARKING_MQTT_SITE:-demo}
      PARKING_MQTT_CONFIG_URL: http://nginx/api/system/mqtt-config
      PARKING_TELEMETRY_URL: http://nginx/api/telemetry/sensors
      PARKING_TELEMETRY_TOKEN: ${PARKING_TELEMETRY_TOKEN:-}
    depends_on:
      emqx:
        condition: service_healthy
      nginx:
        condition: service_started
    networks:
      - parking_net
    restart: unless-stopped

  # 7. ALWAYS-ON ROUTE QUEUE WORKER (SCALABLE)
  queue-worker:
    build:
      context: ./docker/laravel
    user: "${PARKING_UID:-1000}:${PARKING_GID:-1000}"
    command: ["php", "artisan", "queue:work", "database", "--queue=parking", "--sleep=1", "--tries=3", "--timeout=15"]
    environment:
      TZ: Asia/Jakarta
    volumes:
      - ./backend/laravel:/var/www
    depends_on:
      postgres:
        condition: service_healthy
      redis:
        condition: service_healthy
      algorithm:
        condition: service_healthy
    networks:
      - parking_net
    restart: unless-stopped

networks:
  parking_net:
    driver: bridge

volumes:
  pgdata:
  redisdata:
  emqx_data:
  emqx_log:
EOF
    echo "${C_GREEN}- docker-compose.yml berhasil dibuat.${C_RESET}"
else
    echo "${C_GRAY}- docker-compose.yml sudah ada.${C_RESET}"
fi
echo ""

# 5. Dockerfiles & Configs (fallback jika belum ada)
show_step_progress 5 "Memeriksa Dockerfiles & konfigurasi layanan..."

LARAVEL_DOCKER_PATH="$SCRIPT_ROOT/docker/laravel/Dockerfile"
if [[ ! -f "$LARAVEL_DOCKER_PATH" ]]; then
    cat > "$LARAVEL_DOCKER_PATH" <<'EOF'
FROM php:8.4-fpm-alpine

RUN apk add --no-cache \
    libpng \
    libpng-dev \
    libjpeg-turbo-dev \
    freetype-dev \
    zip \
    libzip-dev \
    libpq-dev \
    bash

RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo pdo_mysql pdo_pgsql gd zip

# Install Redis extension for PHP
RUN apk add --no-cache pcre-dev $PHPIZE_DEPS \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del pcre-dev $PHPIZE_DEPS

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /var/www
EOF
fi

NGINX_CONF_PATH="$SCRIPT_ROOT/docker/nginx/default.conf"
if [[ ! -f "$NGINX_CONF_PATH" ]]; then
    cat > "$NGINX_CONF_PATH" <<'EOF'
server {
    listen 80;
    index index.php index.html;
    server_name localhost;
    root /var/www/public;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        try_files $uri =404;
        fastcgi_split_path_info ^(.+\.php)(/.+)$;
        fastcgi_pass laravel:9000;
        fastcgi_index index.php;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param PATH_INFO $fastcgi_path_info;
    }
}
EOF
fi

PYTHON_DOCKER_PATH="$SCRIPT_ROOT/docker/python/Dockerfile"
if [[ ! -f "$PYTHON_DOCKER_PATH" ]]; then
    cat > "$PYTHON_DOCKER_PATH" <<'EOF'
FROM python:3.11-slim
WORKDIR /app
ENV PYTHONDONTWRITEBYTECODE=1
COPY algorithm/requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY algorithm/parking_planner/ ./parking_planner/
CMD ["uvicorn", "parking_planner.main:app", "--host", "0.0.0.0", "--port", "8001"]
EOF
fi

PYTHON_DOCKERIGNORE_PATH="$SCRIPT_ROOT/docker/python/Dockerfile.dockerignore"
if [[ ! -f "$PYTHON_DOCKERIGNORE_PATH" ]]; then
    cat > "$PYTHON_DOCKERIGNORE_PATH" <<'EOF'
*
!algorithm/
!algorithm/requirements.txt
!algorithm/parking_planner/
!algorithm/parking_planner/**
**/__pycache__/
**/*.py[cod]
EOF
fi

echo "${C_GREEN}- Konfigurasi Dockerfiles siap.${C_RESET}"
echo ""

# 6. Inisialisasi Backend Framework (Laravel 12)
show_step_progress 6 "Memeriksa source code Backend (Laravel 12)..."
LARAVEL_DIR="$SCRIPT_ROOT/backend/laravel"
ARTISAN_PATH="$LARAVEL_DIR/artisan"
if [[ -f "$ARTISAN_PATH" ]]; then
    echo "${C_GREEN}- Source code Laravel ditemukan.${C_RESET}"
else
    echo "${C_CYAN}- Mengunduh Laravel skeleton via Composer Docker...${C_RESET}"
    docker run --rm -u "${HOST_UID}:${HOST_GID}" -e COMPOSER_HOME=/tmp/composer \
        -v "$SCRIPT_ROOT/backend:/app" composer \
        sh -c "composer create-project 'laravel/laravel:^12.0' /tmp/laravel --prefer-dist && mkdir -p /app/laravel && cp -r /tmp/laravel/. /app/laravel/"
    if [[ ! -f "$ARTISAN_PATH" ]]; then
        echo "${C_RED}[ERROR] Gagal mengunduh Laravel. Cek koneksi internet Anda.${C_RESET}"
        exit 1
    fi
    echo "${C_GREEN}- Laravel berhasil diunduh.${C_RESET}"
fi
echo ""

# 7. Konfigurasi .env Laravel
show_step_progress 7 "Menyiapkan backend/laravel/.env..."
LARAVEL_ENV_PATH="$LARAVEL_DIR/.env"
LARAVEL_ENV_EXAMPLE_PATH="$LARAVEL_DIR/.env.example"
CREATED_LARAVEL_ENV=false

if [[ ! -f "$LARAVEL_ENV_PATH" && -f "$LARAVEL_ENV_EXAMPLE_PATH" ]]; then
    cp "$LARAVEL_ENV_EXAMPLE_PATH" "$LARAVEL_ENV_PATH"
    CREATED_LARAVEL_ENV=true
fi

if [[ -f "$LARAVEL_ENV_PATH" ]]; then
    set_dotenv_key "$LARAVEL_ENV_PATH" "APP_URL" "http://localhost:${WEB_PORT}" false
    set_dotenv_key "$LARAVEL_ENV_PATH" "DB_CONNECTION" "pgsql" false
    set_dotenv_key "$LARAVEL_ENV_PATH" "DB_HOST" "postgres" true
    set_dotenv_key "$LARAVEL_ENV_PATH" "DB_PORT" "5432" true
    set_dotenv_key "$LARAVEL_ENV_PATH" "DB_DATABASE" "$PG_DB" true
    set_dotenv_key "$LARAVEL_ENV_PATH" "DB_USERNAME" "$PG_USER" true
    set_dotenv_key "$LARAVEL_ENV_PATH" "DB_PASSWORD" "$PG_PASS" true
    set_dotenv_key "$LARAVEL_ENV_PATH" "REDIS_HOST" "redis" false

    if [[ "$CREATED_LARAVEL_ENV" == "true" ]]; then
        set_dotenv_key "$LARAVEL_ENV_PATH" "CACHE_STORE" "redis" false
        set_dotenv_key "$LARAVEL_ENV_PATH" "QUEUE_CONNECTION" "database" false
        set_dotenv_key "$LARAVEL_ENV_PATH" "SESSION_DRIVER" "database" false
    fi

    if ! grep -Eq '^[[:space:]]*PARKING_ALGORITHM_URL=' "$LARAVEL_ENV_PATH"; then
        set_dotenv_key "$LARAVEL_ENV_PATH" "PARKING_ALGORITHM_URL" "http://algorithm:8001" false
    fi

    echo "${C_GREEN}- Konfigurasi database, Redis, dan planner di backend/laravel/.env siap.${C_RESET}"
else
    echo "${C_RED}[ERROR] File backend/laravel/.env dan .env.example tidak ditemukan.${C_RESET}"
    exit 1
fi
echo ""

# 8. Build & Jalankan Layanan Inti Docker (tanpa queue-worker dulu agar tidak crash sebelum composer install)
show_step_progress 8 "Membangun dan menjalankan layanan inti Docker..."
run_tracked "Docker Compose Up" \
    docker compose up -d --build --wait --wait-timeout 120 \
    postgres redis emqx laravel nginx algorithm mqtt-subscriber
echo ""

# 9. Dependensi PHP, APP_KEY, Migrasi, Seeder Topologi 2 Lantai & Queue Worker
show_step_progress 9 "Memasang dependensi Laravel, migrasi, seeder topologi, dan queue-worker..."
docker compose exec -T -u 0:0 laravel sh -c \
    "mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache && chown -R ${HOST_UID}:${HOST_GID} storage bootstrap/cache && chmod -R ug+rwX storage bootstrap/cache" \
    2>/dev/null || true

COMPOSER_ARGS=(compose exec -T)
if [[ "$HOST_UID" == "0" ]]; then
    COMPOSER_ARGS+=(-e COMPOSER_ALLOW_SUPERUSER=1)
fi
COMPOSER_ARGS+=(laravel composer install --no-interaction)

run_tracked "Composer Install" docker "${COMPOSER_ARGS[@]}"

if ! grep -Eq '^APP_KEY=[[:space:]]*[^[:space:]]+' "$LARAVEL_ENV_PATH"; then
    docker compose exec -T laravel php artisan key:generate --force
fi

docker compose exec -T laravel php artisan migrate --force

# Jalankan RealTwoFloorGarageSeeder otomatis jika database slot masih kosong
SLOT_COUNT=$(docker compose exec -T laravel php <<'PHP' 2>/dev/null | tr -d '[:space:]' || true
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo Illuminate\Support\Facades\DB::table('parking_slots')->count();
PHP
)

if [[ "$SLOT_COUNT" == "0" ]]; then
    echo "${C_CYAN}- Database slot masih kosong. Menjalankan RealTwoFloorGarageSeeder (L1 A-H, L2 I-P, 32 sensor)...${C_RESET}"
    run_tracked "Seed Topologi 2 Lantai" \
        docker compose exec -T laravel php artisan db:seed --class=RealTwoFloorGarageSeeder --force
    echo "${C_GREEN}- Seeder topologi 2 lantai selesai.${C_RESET}"
else
    echo "${C_GRAY}- Topologi sudah terisi (${SLOT_COUNT:-?} slot). Melewati seeder agar data tidak tertimpa.${C_RESET}"
fi

# Buat akun staff/operator default otomatis jika tabel users masih kosong
OP_SEED_RESULT=$(docker compose exec -T laravel php <<'PHP' 2>/dev/null | tr -d '[:space:]' || true
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (App\Models\User::count() === 0) {
    App\Models\User::create([
        'name' => 'Operator Smart Parking',
        'email' => 'operator@smartparking.local',
        'password' => Illuminate\Support\Facades\Hash::make('password123'),
        'email_verified_at' => now(),
    ]);
    echo 'CREATED';
} else {
    echo 'EXISTS:' . App\Models\User::count();
}
PHP
)

if [[ "$OP_SEED_RESULT" == "CREATED" ]]; then
    echo "${C_GREEN}- Akun operator default dibuat: operator@smartparking.local / password123${C_RESET}"
elif [[ "$OP_SEED_RESULT" == EXISTS:* ]]; then
    echo "${C_GRAY}- Akun operator sudah ada (${OP_SEED_RESULT}). Melewati pembuatan akun default.${C_RESET}"
else
    echo "${C_YELLOW}[WARNING] Tidak dapat memverifikasi akun operator (${OP_SEED_RESULT}).${C_RESET}"
fi

# Jalankan queue-worker setelah vendor/, .env, dan migrasi siap
run_tracked "Start Queue Worker" \
    docker compose up -d --build --wait --wait-timeout 60 queue-worker

docker compose ps
echo "${C_GREEN}- Backend, database, dan queue-worker siap.${C_RESET}"
echo ""

# 10. Build Aset Frontend (Vite / Tailwind / JS)
show_step_progress 10 "Membangun aset frontend (Vite & Tailwind)..."
if command -v npm >/dev/null 2>&1; then
    echo "${C_CYAN}- Menggunakan Node.js / npm lokal...${C_RESET}"
    if [[ -f "$LARAVEL_DIR/package-lock.json" ]]; then
        run_tracked "NPM Install" bash -c 'cd "$1" && npm ci' _ "$LARAVEL_DIR"
    else
        run_tracked "NPM Install" bash -c 'cd "$1" && npm install --no-package-lock' _ "$LARAVEL_DIR"
    fi
    run_tracked "Vite Build" bash -c 'cd "$1" && npm run build' _ "$LARAVEL_DIR"
else
    echo "${C_CYAN}- npm lokal tidak ditemukan. Membangun aset via Docker (node:20-alpine)...${C_RESET}"
    run_tracked "Vite Build (Docker)" \
        docker run --rm -u "${HOST_UID}:${HOST_GID}" -e HOME=/tmp \
        -v "${LARAVEL_DIR}:/app" -w /app node:20-alpine \
        sh -c "if [ -f package-lock.json ]; then npm ci; else npm install --no-package-lock; fi && npm run build"
fi
echo "${C_GREEN}- Aset frontend berhasil dibangun (backend/laravel/public/build).${C_RESET}"
echo ""

# 11. Smoke Test & Ringkasan
show_step_progress 11 "Memverifikasi layanan (Smoke Test)..."
WEB_URL="http://localhost:${WEB_PORT}"
PLANNER_URL="http://localhost:${PLANNER_PORT}/health"

if WEB_STATUS=$(http_check "$WEB_URL" 2>/dev/null) && [[ "$WEB_STATUS" =~ ^[23] ]]; then
    echo "${C_GREEN}- Web Laravel OK (HTTP ${WEB_STATUS}): ${WEB_URL}${C_RESET}"
else
    echo "${C_YELLOW}[WARNING] Web Laravel belum merespons di ${WEB_URL}. Cek 'docker compose logs nginx laravel'.${C_RESET}"
fi

if PLANNER_STATUS=$(http_check "$PLANNER_URL" 2>/dev/null) && [[ "$PLANNER_STATUS" =~ ^[23] ]]; then
    echo "${C_GREEN}- Algorithm FastAPI OK (HTTP ${PLANNER_STATUS}): ${PLANNER_URL}${C_RESET}"
else
    echo "${C_YELLOW}[WARNING] Algorithm FastAPI belum merespons di ${PLANNER_URL}. Cek 'docker compose logs algorithm'.${C_RESET}"
fi

TOTAL_ELAPSED=$(format_elapsed $(( $(date +%s) - SETUP_START_TS )))

echo ""
echo "${C_GREEN}[####################] 100% | Setup selesai dalam ${TOTAL_ELAPSED}!${C_RESET}"
echo "${C_GREEN}========================================================${C_RESET}"
echo "${C_GREEN}   SMART PARKING IOT BERHASIL DISIAPKAN!${C_RESET}"
echo "${C_GREEN}========================================================${C_RESET}"
echo "[Web & API]"
echo "Halaman Pengemudi   : ${WEB_URL}/"
echo "Simulasi / Preview  : ${WEB_URL}/preview"
echo "Panel Operator      : ${WEB_URL}/operator"
echo "Login Operator      : operator@smartparking.local / password123 (default baru)"
echo "Algorithm Health    : ${PLANNER_URL}"
echo ""
echo "[Data Layer (Internal Docker)]"
echo "PostgreSQL          : postgres:5432 (DB: ${PG_DB})"
echo "Redis Cache/Queue   : redis:6379"
echo ""
echo "[IoT Message Broker (EMQX)]"
echo "EMQX Dashboard      : http://localhost:${EMQX_PORT}"
echo "MQTT TCP Port       : localhost:${MQTT_PORT}"
echo "MQTT WebSockets     : ws://localhost:${MQTT_WS_PORT}/mqtt"
echo "${C_GREEN}========================================================${C_RESET}"
