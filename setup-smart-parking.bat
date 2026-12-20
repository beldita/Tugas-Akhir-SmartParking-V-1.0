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
$Utf8NoBom = New-Object System.Text.UTF8Encoding $false
if ($MyInvocation.MyCommand.Path) {
    $ScriptRoot = Split-Path -Parent $MyInvocation.MyCommand.Path
} else {
    $ScriptRoot = (Get-Location).Path
}
Set-Location $ScriptRoot

function Read-DotEnvValue {
    param(
        [string]$FilePath,
        [string]$Key,
        [string]$DefaultValue
    )
    if (Test-Path $FilePath) {
        $match = Select-String -Path $FilePath -Pattern "^\s*${Key}\s*=\s*(.*)\s*$" | Select-Object -First 1
        if ($match) {
            $val = $match.Matches[0].Groups[1].Value.Trim().Trim('"').Trim("'")
            if ($val) { return $val }
        }
    }
    return $DefaultValue
}

$TotalSteps = 11
$SetupStopwatch = [System.Diagnostics.Stopwatch]::StartNew()

function Format-Elapsed {
    param([TimeSpan]$Span)
    if ($Span.TotalMinutes -ge 1) {
        return ("{0}m {1:00}d" -f [int][math]::Floor($Span.TotalMinutes), $Span.Seconds)
    }
    return ("{0}d" -f [int][math]::Floor($Span.TotalSeconds))
}

function Show-StepProgress {
    param(
        [int]$Step,
        [string]$Title
    )
    $pct = [int][math]::Floor((($Step - 1) / $TotalSteps) * 100)
    $filled = [int][math]::Floor($pct / 5)
    $empty = 20 - $filled
    $bar = ("#" * $filled) + ("-" * $empty)
    Write-Progress -Activity "Smart Parking IoT Setup" -Status "[$Step/$TotalSteps] $Title" -PercentComplete $pct
    try { $Host.UI.RawUI.WindowTitle = "Smart Parking Setup ($pct%) - [$Step/$TotalSteps] $Title" } catch {}
    Write-Host ("[{0}] {1,3}% | [{2}/{3}] {4}" -f $bar, $pct, $Step, $TotalSteps, $Title) -ForegroundColor Yellow
}

function Read-AppendedText {
    param(
        [string]$Path,
        [ref]$Offset
    )
    if (-not (Test-Path $Path)) { return "" }
    $fs = $null
    try {
        $fs = [System.IO.File]::Open($Path, [System.IO.FileMode]::Open, [System.IO.FileAccess]::Read, [System.IO.FileShare]::ReadWrite)
        if ($fs.Length -le $Offset.Value) { return "" }
        $null = $fs.Seek($Offset.Value, [System.IO.SeekOrigin]::Begin)
        $len = [int]($fs.Length - $Offset.Value)
        $buf = New-Object byte[] $len
        $read = $fs.Read($buf, 0, $len)
        $Offset.Value += $read
        return [System.Text.Encoding]::UTF8.GetString($buf, 0, $read)
    } catch {
        return ""
    } finally {
        if ($fs) { $fs.Dispose() }
    }
}

function Invoke-TrackedCommand {
    param(
        [string]$FilePath,
        [string]$ArgumentList,
        [string]$Label,
        [int]$StepPct,
        [string]$WorkingDirectory = $ScriptRoot,
        [int]$HeartbeatSeconds = 10
    )
    $outFile = Join-Path $env:TEMP ("sp_out_" + [Guid]::NewGuid().ToString("N") + ".log")
    $errFile = Join-Path $env:TEMP ("sp_err_" + [Guid]::NewGuid().ToString("N") + ".log")
    $sw = [System.Diagnostics.Stopwatch]::StartNew()
    $outOffset = [long]0
    $errOffset = [long]0
    $lastActivity = Get-Date
    $proc = $null
    try {
        $proc = Start-Process -FilePath $FilePath -ArgumentList $ArgumentList -WorkingDirectory $WorkingDirectory -NoNewWindow -PassThru -RedirectStandardOutput $outFile -RedirectStandardError $errFile
        # Cache Handle agar $proc.ExitCode tidak bernilai $null di Windows PowerShell 5.1
        $null = $proc.Handle
        while (-not $proc.HasExited) {
            Start-Sleep -Milliseconds 400
            $outChunk = Read-AppendedText -Path $outFile -Offset ([ref]$outOffset)
            $errChunk = Read-AppendedText -Path $errFile -Offset ([ref]$errOffset)
            if ($outChunk) {
                Write-Host $outChunk -NoNewline
                $lastActivity = Get-Date
            }
            if ($errChunk) {
                Write-Host $errChunk -NoNewline
                $lastActivity = Get-Date
            }
            $elapsedStr = Format-Elapsed $sw.Elapsed
            Write-Progress -Activity "Smart Parking IoT Setup" -Status "$Label (berjalan $elapsedStr)" -PercentComplete $StepPct
            try { $Host.UI.RawUI.WindowTitle = "Smart Parking Setup ($StepPct%) - $Label [$elapsedStr]" } catch {}
            if (((Get-Date) - $lastActivity).TotalSeconds -ge $HeartbeatSeconds) {
                Write-Host ("   ... [{0}] masih berjalan ({1}, PID {2}) - tidak stuck, sedang memproses..." -f $Label, $elapsedStr, $proc.Id) -ForegroundColor DarkCyan
                $lastActivity = Get-Date
            }
        }
        $proc.WaitForExit()
        $outChunk = Read-AppendedText -Path $outFile -Offset ([ref]$outOffset)
        $errChunk = Read-AppendedText -Path $errFile -Offset ([ref]$errOffset)
        if ($outChunk) { Write-Host $outChunk -NoNewline }
        if ($errChunk) { Write-Host $errChunk -NoNewline }
        $sw.Stop()
        $exitCode = $proc.ExitCode
        if ($null -eq $exitCode) { $exitCode = 0 }
        Write-Host ("- {0} selesai dalam {1}." -f $Label, (Format-Elapsed $sw.Elapsed)) -ForegroundColor DarkGreen
        return [int]$exitCode
    } finally {
        if (Test-Path $outFile) { Remove-Item $outFile -Force -ErrorAction SilentlyContinue }
        if (Test-Path $errFile) { Remove-Item $errFile -Force -ErrorAction SilentlyContinue }
    }
}

Write-Host "========================================================" -ForegroundColor Cyan
Write-Host "   SMART PARKING IOT - WINDOWS ONE-CLICK SETUP" -ForegroundColor Cyan
Write-Host "========================================================" -ForegroundColor Cyan
Write-Host ""

# 1. Cek Docker Desktop & Compose
Show-StepProgress -Step 1 -Title "Memeriksa Docker Engine & Docker Compose..."
$prevEap = $ErrorActionPreference
$ErrorActionPreference = "Continue"
try {
    docker info >$null 2>$null
    if ($LASTEXITCODE -ne 0) {
        throw "Docker belum berjalan."
    }
    docker compose version >$null 2>$null
    if ($LASTEXITCODE -ne 0) {
        throw "Docker Compose v2 tidak ditemukan."
    }
    Write-Host "- Docker Engine & Compose OK." -ForegroundColor Green
} catch {
    Write-Host "[ERROR] Docker belum berjalan atau Docker Compose tidak tersedia. Silakan jalankan Docker Desktop terlebih dahulu!" -ForegroundColor Red
    exit 1
} finally {
    $ErrorActionPreference = $prevEap
}
Write-Host ""

# 2. Arsitektur Direktori
Show-StepProgress -Step 2 -Title "Memastikan struktur direktori proyek..."
$dirs = @(
    "backend",
    "algorithm\parking_planner",
    "algorithm\worker",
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

# 3. Root .env untuk Docker Compose
Show-StepProgress -Step 3 -Title "Menyiapkan konfigurasi root (.env)..."
$rootEnvPath = Join-Path $ScriptRoot ".env"
$rootEnvExamplePath = Join-Path $ScriptRoot ".env.example"
if (-not (Test-Path $rootEnvPath)) {
    if (Test-Path $rootEnvExamplePath) {
        Copy-Item $rootEnvExamplePath $rootEnvPath
        Write-Host "- Root .env dibuat dari .env.example." -ForegroundColor Green
    } else {
        Write-Host "- .env.example tidak ditemukan, memakai default Docker Compose." -ForegroundColor DarkGray
    }
} else {
    Write-Host "- Root .env sudah ada." -ForegroundColor DarkGray
}

# Di Windows Docker Desktop, bind mount dimiliki UID/GID 0:0; set 0 agar composer/storage tidak Permission denied
if (Test-Path $rootEnvPath) {
    $rootEnvContent = [System.IO.File]::ReadAllText($rootEnvPath)
    if ($rootEnvContent -match '(?m)^PARKING_UID=') {
        $rootEnvContent = $rootEnvContent -replace '(?m)^PARKING_UID=.*', 'PARKING_UID=0'
    } else {
        $rootEnvContent = $rootEnvContent.TrimEnd() + "`nPARKING_UID=0`n"
    }
    if ($rootEnvContent -match '(?m)^PARKING_GID=') {
        $rootEnvContent = $rootEnvContent -replace '(?m)^PARKING_GID=.*', 'PARKING_GID=0'
    } else {
        $rootEnvContent = $rootEnvContent.TrimEnd() + "`nPARKING_GID=0`n"
    }
    [System.IO.File]::WriteAllText($rootEnvPath, $rootEnvContent, $Utf8NoBom)
    Write-Host "- PARKING_UID=0 dan PARKING_GID=0 disetel untuk kompatibilitas Docker Desktop Windows." -ForegroundColor Green
}

$pgUser      = Read-DotEnvValue $rootEnvPath "POSTGRES_USER" "root"
$pgPass      = Read-DotEnvValue $rootEnvPath "POSTGRES_PASSWORD" "root"
$pgDb        = Read-DotEnvValue $rootEnvPath "POSTGRES_DB" "smart_parking"
$webPort     = Read-DotEnvValue $rootEnvPath "PARKING_WEB_PORT" "8100"
$plannerPort = Read-DotEnvValue $rootEnvPath "PARKING_PLANNER_PORT" "8101"
$mqttPort    = Read-DotEnvValue $rootEnvPath "PARKING_MQTT_PORT" "1884"
$mqttWsPort  = Read-DotEnvValue $rootEnvPath "PARKING_MQTT_WS_PORT" "8085"
$emqxPort    = Read-DotEnvValue $rootEnvPath "PARKING_EMQX_DASHBOARD_PORT" "18084"
Write-Host ""

# 4. Konfigurasi Docker Compose (fallback jika file belum ada)
Show-StepProgress -Step 4 -Title "Menyiapkan konfigurasi Infrastruktur (docker-compose.yml)..."
$composePath = Join-Path $ScriptRoot "docker-compose.yml"
if (-not (Test-Path $composePath)) {
    $composeContent = @'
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
'@
    [System.IO.File]::WriteAllText($composePath, $composeContent, $Utf8NoBom)
    Write-Host "- docker-compose.yml berhasil dibuat." -ForegroundColor Green
} else {
    Write-Host "- docker-compose.yml sudah ada." -ForegroundColor DarkGray
}
Write-Host ""

# 5. Dockerfiles & Configs (fallback jika belum ada)
Show-StepProgress -Step 5 -Title "Memeriksa Dockerfiles & konfigurasi layanan..."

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
    [System.IO.File]::WriteAllText($laravelDockerPath, $laravelDockerContent, $Utf8NoBom)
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
    [System.IO.File]::WriteAllText($nginxConfPath, $nginxConfContent, $Utf8NoBom)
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
    [System.IO.File]::WriteAllText($pythonDockerPath, $pythonDockerContent, $Utf8NoBom)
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
    [System.IO.File]::WriteAllText($pythonDockerIgnorePath, $pythonDockerIgnoreContent, $Utf8NoBom)
}

Write-Host "- Konfigurasi Dockerfiles siap." -ForegroundColor Green
Write-Host ""

# 6. Inisialisasi Backend Framework (Laravel 12)
Show-StepProgress -Step 6 -Title "Memeriksa source code Backend (Laravel 12)..."
$laravelDir = Join-Path $ScriptRoot "backend\laravel"
$artisanPath = Join-Path $laravelDir "artisan"
if (Test-Path $artisanPath) {
    Write-Host "- Source code Laravel ditemukan." -ForegroundColor Green
} else {
    Write-Host "- Mengunduh Laravel skeleton via Composer Docker..." -ForegroundColor Cyan
    $backendDir = Join-Path $ScriptRoot "backend"
    docker run --rm -v "${backendDir}:/app" composer sh -c "composer create-project 'laravel/laravel:^12.0' /tmp/laravel --prefer-dist && cp -r /tmp/laravel/. /app/laravel/"
    if (-not (Test-Path $artisanPath)) {
        Write-Host "[ERROR] Gagal mengunduh Laravel. Cek koneksi internet Anda." -ForegroundColor Red
        exit 1
    }
    Write-Host "- Laravel berhasil diunduh." -ForegroundColor Green
}
Write-Host ""

# 7. Konfigurasi .env Laravel
Show-StepProgress -Step 7 -Title "Menyiapkan backend\laravel\.env..."
$envPath = Join-Path $laravelDir ".env"
$envExamplePath = Join-Path $laravelDir ".env.example"
$createdLaravelEnv = $false
if (-not (Test-Path $envPath) -and (Test-Path $envExamplePath)) {
    Copy-Item $envExamplePath $envPath
    $createdLaravelEnv = $true
}

if (Test-Path $envPath) {
    $envContent = [System.IO.File]::ReadAllText($envPath)
    $envContent = $envContent -replace '(?m)^APP_URL=.*', "APP_URL=http://localhost:${webPort}"
    $envContent = $envContent -replace '(?m)^DB_CONNECTION=.*', 'DB_CONNECTION=pgsql'
    $envContent = $envContent -replace '(?m)^#?\s*DB_HOST=.*', 'DB_HOST=postgres'
    $envContent = $envContent -replace '(?m)^#?\s*DB_PORT=.*', 'DB_PORT=5432'
    $envContent = $envContent -replace '(?m)^#?\s*DB_DATABASE=.*', "DB_DATABASE=${pgDb}"
    $envContent = $envContent -replace '(?m)^#?\s*DB_USERNAME=.*', "DB_USERNAME=${pgUser}"
    $envContent = $envContent -replace '(?m)^#?\s*DB_PASSWORD=.*', "DB_PASSWORD=${pgPass}"
    $envContent = $envContent -replace '(?m)^REDIS_HOST=.*', 'REDIS_HOST=redis'
    if ($createdLaravelEnv) {
        $envContent = $envContent -replace '(?m)^CACHE_STORE=.*', 'CACHE_STORE=redis'
        $envContent = $envContent -replace '(?m)^QUEUE_CONNECTION=.*', 'QUEUE_CONNECTION=database'
        $envContent = $envContent -replace '(?m)^SESSION_DRIVER=.*', 'SESSION_DRIVER=database'
    }
    if ($envContent -notmatch '(?m)^PARKING_ALGORITHM_URL=') {
        $envContent = $envContent.TrimEnd() + "`nPARKING_ALGORITHM_URL=http://algorithm:8001`n"
    }
    [System.IO.File]::WriteAllText($envPath, $envContent, $Utf8NoBom)
    Write-Host "- Konfigurasi database, Redis, dan planner di backend\laravel\.env siap." -ForegroundColor Green
} else {
    Write-Host "[ERROR] File backend\laravel\.env dan .env.example tidak ditemukan." -ForegroundColor Red
    exit 1
}
Write-Host ""

# 8. Build & Jalankan Layanan Inti Docker (tanpa queue-worker dulu agar tidak crash sebelum composer install)
Show-StepProgress -Step 8 -Title "Membangun dan menjalankan layanan inti Docker..."
$ErrorActionPreference = "Continue"
$code = Invoke-TrackedCommand -FilePath "docker" -ArgumentList "compose up -d --build --wait --wait-timeout 120 postgres redis emqx laravel nginx algorithm mqtt-subscriber" -Label "Docker Compose Up" -StepPct 65
if ($code -ne 0) {
    Write-Host "[ERROR] docker compose up gagal (exit code: $code)." -ForegroundColor Red
    exit 1
}
Write-Host ""

# 9. Dependensi PHP, APP_KEY, Migrasi, Seeder Topologi 2 Lantai & Queue Worker
Show-StepProgress -Step 9 -Title "Memasang dependensi Laravel, migrasi, seeder topologi, dan queue-worker..."
docker compose exec -T -u 0:0 laravel sh -c "chmod -R 777 storage bootstrap/cache 2>/dev/null || true"
Write-Host "- Info: Tahap Composer (terutama autoload) di Docker Windows bisa memakan 1-3 menit. Indikator aktif muncul tiap 10 detik." -ForegroundColor DarkGray
$code = Invoke-TrackedCommand -FilePath "docker" -ArgumentList "compose exec -T -u 0:0 -e COMPOSER_ALLOW_SUPERUSER=1 laravel composer install --no-interaction" -Label "Composer Install" -StepPct 75
if ($code -ne 0) { exit 1 }

if (-not (Select-String -Quiet -Path $envPath -Pattern '^APP_KEY=\s*\S+')) {
    docker compose exec -T laravel php artisan key:generate --force
    if ($LASTEXITCODE -ne 0) { exit 1 }
}

docker compose exec -T laravel php artisan migrate --force
if ($LASTEXITCODE -ne 0) { exit 1 }

# Jalankan RealTwoFloorGarageSeeder otomatis jika database slot masih kosong
$slotCountScript = @'
<?php
require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
echo Illuminate\Support\Facades\DB::table('parking_slots')->count();
'@
$slotCountRaw = ($slotCountScript | docker compose exec -T laravel php 2>$null) -join ""
$slotCount = $slotCountRaw.Trim()
if ($slotCount -eq "0") {
    Write-Host "- Database slot masih kosong. Menjalankan RealTwoFloorGarageSeeder (L1 A-H, L2 I-P, 32 sensor)..." -ForegroundColor Cyan
    $code = Invoke-TrackedCommand -FilePath "docker" -ArgumentList "compose exec -T laravel php artisan db:seed --class=RealTwoFloorGarageSeeder --force" -Label "Seed Topologi 2 Lantai" -StepPct 78
    if ($code -ne 0) { exit 1 }
    Write-Host "- Seeder topologi 2 lantai selesai." -ForegroundColor Green
} else {
    Write-Host "- Topologi sudah terisi ($slotCount slot). Melewati seeder agar data tidak tertimpa." -ForegroundColor DarkGray
}

# Buat akun staff/operator default otomatis jika tabel users masih kosong
$operatorSeedScript = @'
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
'@
$opSeedResult = (($operatorSeedScript | docker compose exec -T laravel php 2>$null) -join "").Trim()
if ($opSeedResult -eq "CREATED") {
    Write-Host "- Akun operator default dibuat: operator@smartparking.local / password123" -ForegroundColor Green
} elseif ($opSeedResult -like "EXISTS:*") {
    Write-Host "- Akun operator sudah ada ($opSeedResult). Melewati pembuatan akun default." -ForegroundColor DarkGray
} else {
    Write-Host "[WARNING] Tidak dapat memverifikasi akun operator ($opSeedResult)." -ForegroundColor Yellow
}

# Jalankan queue-worker setelah vendor/, .env, dan migrasi siap
$code = Invoke-TrackedCommand -FilePath "docker" -ArgumentList "compose up -d --build --wait --wait-timeout 60 queue-worker" -Label "Start Queue Worker" -StepPct 80
if ($code -ne 0) {
    Write-Host "[ERROR] Gagal menjalankan queue-worker." -ForegroundColor Red
    exit 1
}
docker compose ps
Write-Host "- Backend, database, dan queue-worker siap." -ForegroundColor Green
$ErrorActionPreference = "Stop"
Write-Host ""

# 10. Build Aset Frontend (Vite / Tailwind / JS)
Show-StepProgress -Step 10 -Title "Membangun aset frontend (Vite & Tailwind)..."
$ErrorActionPreference = "Continue"
$npmCmd = Get-Command npm -ErrorAction SilentlyContinue
if ($npmCmd) {
    Write-Host "- Menggunakan Node.js / npm lokal..." -ForegroundColor Cyan
    if (Test-Path (Join-Path $laravelDir "package-lock.json")) {
        $code = Invoke-TrackedCommand -FilePath "cmd.exe" -ArgumentList "/c npm ci" -Label "NPM Install" -StepPct 86 -WorkingDirectory $laravelDir
    } else {
        $code = Invoke-TrackedCommand -FilePath "cmd.exe" -ArgumentList "/c npm install --no-package-lock" -Label "NPM Install" -StepPct 86 -WorkingDirectory $laravelDir
    }
    if ($code -ne 0) { exit 1 }
    $code = Invoke-TrackedCommand -FilePath "cmd.exe" -ArgumentList "/c npm run build" -Label "Vite Build" -StepPct 90 -WorkingDirectory $laravelDir
    if ($code -ne 0) { exit 1 }
} else {
    Write-Host "- npm lokal tidak ditemukan. Membangun aset via Docker (node:20-alpine)..." -ForegroundColor Cyan
    $dockerNpmArgs = "run --rm -v `"${laravelDir}:/app`" -w /app node:20-alpine sh -c `"if [ -f package-lock.json ]; then npm ci; else npm install --no-package-lock; fi && npm run build`""
    $code = Invoke-TrackedCommand -FilePath "docker" -ArgumentList $dockerNpmArgs -Label "Vite Build (Docker)" -StepPct 88
    if ($code -ne 0) {
        Write-Host "[ERROR] Gagal membangun aset frontend via Docker." -ForegroundColor Red
        exit 1
    }
}
$ErrorActionPreference = "Stop"
Write-Host "- Aset frontend berhasil dibangun (backend\laravel\public\build)." -ForegroundColor Green
Write-Host ""

# 11. Smoke Test & Ringkasan
Show-StepProgress -Step 11 -Title "Memverifikasi layanan (Smoke Test)..."
$webUrl = "http://localhost:${webPort}"
$plannerUrl = "http://localhost:${plannerPort}/health"

try {
    $webResp = Invoke-WebRequest -Uri $webUrl -UseBasicParsing -TimeoutSec 15
    Write-Host "- Web Laravel OK (HTTP $($webResp.StatusCode)): $webUrl" -ForegroundColor Green
} catch {
    Write-Host "[WARNING] Web Laravel belum merespons di $webUrl. Cek 'docker compose logs nginx laravel'." -ForegroundColor Yellow
}

try {
    $plannerResp = Invoke-WebRequest -Uri $plannerUrl -UseBasicParsing -TimeoutSec 15
    Write-Host "- Algorithm FastAPI OK (HTTP $($plannerResp.StatusCode)): $plannerUrl" -ForegroundColor Green
} catch {
    Write-Host "[WARNING] Algorithm FastAPI belum merespons di $plannerUrl. Cek 'docker compose logs algorithm'." -ForegroundColor Yellow
}

$SetupStopwatch.Stop()
Write-Progress -Activity "Smart Parking IoT Setup" -Status "Selesai" -PercentComplete 100 -Completed
try { $Host.UI.RawUI.WindowTitle = "Smart Parking Setup (100%) - Selesai" } catch {}

Write-Host ""
Write-Host ("[####################] 100% | Setup selesai dalam {0}!" -f (Format-Elapsed $SetupStopwatch.Elapsed)) -ForegroundColor Green
Write-Host "========================================================" -ForegroundColor Green
Write-Host "   SMART PARKING IOT BERHASIL DISIAPKAN!" -ForegroundColor Green
Write-Host "========================================================" -ForegroundColor Green
Write-Host "[Web & API]"
Write-Host "Halaman Pengemudi   : $webUrl/"
Write-Host "Simulasi / Preview  : $webUrl/preview"
Write-Host "Panel Operator      : $webUrl/operator"
Write-Host "Login Operator      : operator@smartparking.local / password123 (default baru)"
Write-Host "Algorithm Health    : $plannerUrl"
Write-Host ""
Write-Host "[Data Layer (Internal Docker)]"
Write-Host "PostgreSQL          : postgres:5432 (DB: $pgDb)"
Write-Host "Redis Cache/Queue   : redis:6379"
Write-Host ""
Write-Host "[IoT Message Broker (EMQX)]"
Write-Host "EMQX Dashboard      : http://localhost:${emqxPort}"
Write-Host "MQTT TCP Port       : localhost:${mqttPort}"
Write-Host "MQTT WebSockets     : ws://localhost:${mqttWsPort}/mqtt"
Write-Host "========================================================" -ForegroundColor Green
Write-Host ""
Write-Host "* Tekan Enter untuk menutup jendela ini..." -ForegroundColor Cyan
Read-Host
