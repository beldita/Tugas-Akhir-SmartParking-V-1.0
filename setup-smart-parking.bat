<# :
@echo off
setlocal
cd /d "%~dp0"
powershell -NoProfile -ExecutionPolicy Bypass -Command "Invoke-Expression ([System.IO.File]::ReadAllText('%~f0'))"
if %errorlevel% neq 0 (
    echo.
    echo ========================================================
    echo [!] CRITICAL FAILURE
    echo ========================================================
    echo Terjadi kegagalan pada proses setup.
    echo Jendela ini ditahan untuk keperluan debugging.
    pause
    exit /b %errorlevel%
)
exit /b 0
#>

# PowerShell Script starts here
$ErrorActionPreference = "Stop"
$ScriptRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
if (-not $ScriptRoot) { $ScriptRoot = Get-Location }
Set-Location $ScriptRoot

Write-Host "========================================================" -ForegroundColor Cyan
Write-Host "   ENTERPRISE IOT SMART PARKING SETUP (EXPERT EDITION)" -ForegroundColor Cyan
Write-Host "========================================================" -ForegroundColor Cyan
Write-Host ""

# 1. Cek Docker Desktop
Write-Host "[1/10] Memeriksa Docker Engine..." -ForegroundColor Yellow
try {
    $dockerInfo = docker info 2>&1
    if ($LASTEXITCODE -ne 0) {
        throw "Docker belum berjalan."
    }
    Write-Host "- Docker Engine OK." -ForegroundColor Green
} catch {
    Write-Host "[ERROR] Docker belum berjalan. Silakan jalankan Docker Desktop terlebih dahulu!" -ForegroundColor Red
    exit 1
}
Write-Host ""

# 2. Arsitektur Direktori
Write-Host "[2/10] Membangun arsitektur direktori IoT..." -ForegroundColor Yellow
$dirs = @(
    "backend",
    "algorithm\parking_planner",
    "docker\laravel",
    "docker\nginx",
    "docker\python"
)
foreach ($dir in $dirs) {
    $fullPath = Join-Path $ScriptRoot $dir
    if (-not (Test-Path $fullPath)) {
        New-Item -ItemType Directory -Path $fullPath -Force | Out-Null
    }
}
Write-Host "- Direktori siap." -ForegroundColor Green
Write-Host ""

# 3. Konfigurasi Docker Compose
Write-Host "[3/10] Menyiapkan konfigurasi Infrastruktur (docker-compose.yml)..." -ForegroundColor Yellow
$composePath = Join-Path $ScriptRoot "docker-compose.yml"
if (-not (Test-Path $composePath)) {
    $composeContent = @'
name: smartparking-bela

services:
  # 1. RELATIONAL DATABASE
  postgres:
    image: postgres:15-alpine
    environment:
      POSTGRES_USER: root
      POSTGRES_PASSWORD: root
      POSTGRES_DB: smart_parking
      TZ: Asia/Jakarta
    volumes:
      - pgdata:/var/lib/postgresql/data
    networks:
      - parking_net
    healthcheck:
      test: ["CMD-SHELL", "pg_isready -U root -d smart_parking"]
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

networks:
  parking_net:
    driver: bridge

volumes:
  pgdata:
  redisdata:
  emqx_data:
  emqx_log:
'@
    [System.IO.File]::WriteAllText($composePath, $composeContent, [System.Text.Encoding]::UTF8)
    Write-Host "- docker-compose.yml berhasil dibuat." -ForegroundColor Green
} else {
    Write-Host "- docker-compose.yml sudah ada." -ForegroundColor DarkGray
}
Write-Host ""

# 4. Dockerfiles & Configs
Write-Host "[4/10] Menyiapkan environment sistem..." -ForegroundColor Yellow

$laravelDockerPath = Join-Path $ScriptRoot "docker\laravel\Dockerfile"
if (-not (Test-Path $laravelDockerPath)) {
    $laravelDockerContent = @'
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
'@
    [System.IO.File]::WriteAllText($laravelDockerPath, $laravelDockerContent, [System.Text.Encoding]::UTF8)
}

$nginxConfPath = Join-Path $ScriptRoot "docker\nginx\default.conf"
if (-not (Test-Path $nginxConfPath)) {
    $nginxConfContent = @'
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
'@
    [System.IO.File]::WriteAllText($nginxConfPath, $nginxConfContent, [System.Text.Encoding]::UTF8)
}

$pythonDockerPath = Join-Path $ScriptRoot "docker\python\Dockerfile"
if (-not (Test-Path $pythonDockerPath)) {
    $pythonDockerContent = @'
FROM python:3.11-slim
WORKDIR /app
ENV PYTHONDONTWRITEBYTECODE=1
COPY algorithm/requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt
COPY algorithm/parking_planner/ ./parking_planner/
CMD ["uvicorn", "parking_planner.main:app", "--host", "0.0.0.0", "--port", "8001"]
'@
    [System.IO.File]::WriteAllText($pythonDockerPath, $pythonDockerContent, [System.Text.Encoding]::UTF8)
}

$pythonDockerIgnorePath = Join-Path $ScriptRoot "docker\python\Dockerfile.dockerignore"
if (-not (Test-Path $pythonDockerIgnorePath)) {
    $pythonDockerIgnoreContent = @'
*
!algorithm/
!algorithm/requirements.txt
!algorithm/parking_planner/
!algorithm/parking_planner/**
**/__pycache__/
**/*.py[cod]
'@
    [System.IO.File]::WriteAllText($pythonDockerIgnorePath, $pythonDockerIgnoreContent)
}

$requirementsPath = Join-Path $ScriptRoot "algorithm\requirements.txt"
if (-not (Test-Path $requirementsPath)) {
    $requirementsContent = @'
fastapi==0.104.1
uvicorn==0.24.0.post1
pydantic==2.4.2
redis==5.0.1
'@
    [System.IO.File]::WriteAllText($requirementsPath, $requirementsContent, [System.Text.Encoding]::UTF8)
}

$mainPyPath = Join-Path $ScriptRoot "algorithm\parking_planner\main.py"
if (-not (Test-Path $mainPyPath)) {
    $mainPyContent = @'
from fastapi import FastAPI

app = FastAPI(title="Smart Parking IoT Algorithm Engine")

@app.get("/")
def read_root():
    return {"status": "Operational", "module": "A* & Dijkstra Core"}

@app.get("/health")
def health():
    return {"status": "ok"}
'@
    [System.IO.File]::WriteAllText($mainPyPath, $mainPyContent, [System.Text.Encoding]::UTF8)
}

Write-Host "- Environment sistem siap." -ForegroundColor Green
Write-Host ""

# 5. Inisialisasi Backend Framework (Laravel 12)
Write-Host "[5/10] Inisialisasi Backend Framework (Laravel 12)..." -ForegroundColor Yellow
$artisanPath = Join-Path $ScriptRoot "backend\laravel\artisan"
if (Test-Path $artisanPath) {
    Write-Host "- Source code Laravel ditemukan. Skip instalasi." -ForegroundColor Green
} else {
    Write-Host "- Mengunduh dan menginisialisasi Laravel skeleton via Composer Docker..." -ForegroundColor Cyan
    $backendDir = Join-Path $ScriptRoot "backend"
    docker run --rm -v "${backendDir}:/app" composer sh -c "composer create-project 'laravel/laravel:^12.0' /tmp/laravel --prefer-dist && cp -r /tmp/laravel/. /app/laravel/"
    if (-not (Test-Path $artisanPath)) {
        Write-Host "[ERROR] Gagal mengunduh Laravel. Cek koneksi internet Anda." -ForegroundColor Red
        exit 1
    }
    Write-Host "- Laravel berhasil diunduh." -ForegroundColor Green
}
Write-Host ""

# 6. Konfigurasi .env Laravel untuk Standar IoT
Write-Host "[6/10] Menghubungkan Backend dengan Database & Redis..." -ForegroundColor Yellow
$envPath = Join-Path $ScriptRoot "backend\laravel\.env"
$envExamplePath = Join-Path $ScriptRoot "backend\laravel\.env.example"
if (-not (Test-Path $envPath) -and (Test-Path $envExamplePath)) {
    Copy-Item $envExamplePath $envPath
}

if (Test-Path $envPath) {
    $envContent = Get-Content $envPath -Raw
    $envContent = $envContent -replace '(?m)^DB_CONNECTION=.*', 'DB_CONNECTION=pgsql'
    $envContent = $envContent -replace '(?m)^#?\s*DB_HOST=.*', 'DB_HOST=postgres'
    $envContent = $envContent -replace '(?m)^#?\s*DB_PORT=.*', 'DB_PORT=5432'
    $envContent = $envContent -replace '(?m)^#?\s*DB_DATABASE=.*', 'DB_DATABASE=smart_parking'
    $envContent = $envContent -replace '(?m)^#?\s*DB_USERNAME=.*', 'DB_USERNAME=root'
    $envContent = $envContent -replace '(?m)^#?\s*DB_PASSWORD=.*', 'DB_PASSWORD=root'
    $envContent = $envContent -replace '(?m)^CACHE_STORE=.*', 'CACHE_STORE=redis'
    $envContent = $envContent -replace '(?m)^QUEUE_CONNECTION=.*', 'QUEUE_CONNECTION=redis'
    $envContent = $envContent -replace '(?m)^SESSION_DRIVER=.*', 'SESSION_DRIVER=redis'
    $envContent = $envContent -replace '(?m)^REDIS_HOST=.*', 'REDIS_HOST=redis'
    [System.IO.File]::WriteAllText($envPath, $envContent, [System.Text.Encoding]::UTF8)
    Write-Host "- Kredensial berhasil diinjeksi ke .env Laravel." -ForegroundColor Green
} else {
    Write-Host "- File .env belum ditemukan (akan dikonfigurasi setelah Laravel terpasang)." -ForegroundColor Yellow
}
Write-Host ""

# 7. Build Docker
Write-Host "[7/10] Mengkompilasi arsitektur Container..." -ForegroundColor Yellow
docker compose up -d --build --wait --wait-timeout 120
if ($LASTEXITCODE -ne 0) {
    Write-Host "[ERROR] docker compose up gagal." -ForegroundColor Red
    exit 1
}
Write-Host ""

# 8. Service status
Write-Host "[8/10] Memeriksa status layanan Docker..." -ForegroundColor Yellow
docker compose ps
if ($LASTEXITCODE -ne 0) { exit 1 }
Write-Host ""

# 9. Dependensi dan migrasi
Write-Host "[9/10] Memasang dependensi Laravel dan menjalankan migrasi..." -ForegroundColor Yellow
docker compose exec -T laravel composer install --no-interaction
if ($LASTEXITCODE -ne 0) { exit 1 }
if (-not (Select-String -Quiet -Path $envPath -Pattern '^APP_KEY=\s*\S+')) {
    docker compose exec -T laravel php artisan key:generate
    if ($LASTEXITCODE -ne 0) { exit 1 }
}
docker compose exec -T laravel php artisan migrate
if ($LASTEXITCODE -ne 0) { exit 1 }
Write-Host "- Database structure siap." -ForegroundColor Green
Write-Host ""

# 10. Selesai
Write-Host "[10/10] ENVIRONMENT IOT BERHASIL DIBANGUN!" -ForegroundColor Green
Write-Host "========================================================" -ForegroundColor Green
Write-Host " PORT INFRASTRUKTUR LOKAL:" -ForegroundColor Green
Write-Host "========================================================" -ForegroundColor Green
Write-Host "[API Layer]"
Write-Host "Backend (Laravel)   : http://localhost:8100"
Write-Host "Algorithm (Python)  : http://localhost:8101/health"
Write-Host ""
Write-Host "[Data Layer]"
Write-Host "PostgreSQL          : postgres:5432 (jaringan Compose)"
Write-Host "Redis Cache/Queue   : redis:6379 (jaringan Compose)"
Write-Host ""
Write-Host "[IoT Message Broker]"
Write-Host "EMQX Dashboard      : http://localhost:18084"
Write-Host "MQTT TCP Port       : localhost:1884"
Write-Host "MQTT WebSockets     : ws://localhost:8085/mqtt"
Write-Host "========================================================" -ForegroundColor Green
Write-Host ""
Write-Host "* Tekan Enter untuk menutup jendela ini..." -ForegroundColor Cyan
Read-Host
