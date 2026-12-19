@echo off
setlocal EnableExtensions EnableDelayedExpansion
cd /d "%~dp0"

set "WEB_PORT=8100"
set "PLANNER_PORT=8101"
set "PG_USER=root"
set "PG_DB=smart_parking"
if exist ".env" (
    for /f "usebackq tokens=1,* delims==" %%A in (".env") do (
        if /i "%%A"=="PARKING_WEB_PORT" if not "%%B"=="" set "WEB_PORT=%%B"
        if /i "%%A"=="PARKING_PLANNER_PORT" if not "%%B"=="" set "PLANNER_PORT=%%B"
        if /i "%%A"=="POSTGRES_USER" if not "%%B"=="" set "PG_USER=%%B"
        if /i "%%A"=="POSTGRES_DB" if not "%%B"=="" set "PG_DB=%%B"
    )
)

set "CMD=%~1"
if "%CMD%"=="" goto :help
if /i "%CMD%"=="help" goto :help
if /i "%CMD%"=="setup" goto :setup
if /i "%CMD%"=="start" goto :start
if /i "%CMD%"=="up" goto :up
if /i "%CMD%"=="stop" goto :stop
if /i "%CMD%"=="restart" goto :restart
if /i "%CMD%"=="status" goto :status
if /i "%CMD%"=="logs" goto :logs
if /i "%CMD%"=="migrate" goto :migrate
if /i "%CMD%"=="seed" goto :seed_garage
if /i "%CMD%"=="seed-garage" goto :seed_garage
if /i "%CMD%"=="seed-demo" goto :seed_demo
if /i "%CMD%"=="assets" goto :assets
if /i "%CMD%"=="test" goto :test
if /i "%CMD%"=="smoke" goto :smoke
if /i "%CMD%"=="backup-db" goto :backup_db

echo [ERROR] Perintah tidak dikenal: %CMD%
echo.
goto :help

:setup
call "%~dp0setup-smart-parking.bat"
exit /b %errorlevel%

:start
docker compose up -d --build
exit /b %errorlevel%

:up
docker compose up -d
exit /b %errorlevel%

:stop
docker compose down
exit /b %errorlevel%

:restart
docker compose restart %~2
exit /b %errorlevel%

:status
docker compose ps
exit /b %errorlevel%

:logs
docker compose logs --tail=150 -f %~2
exit /b %errorlevel%

:migrate
docker compose exec -T laravel php artisan migrate --force
exit /b %errorlevel%

:seed_garage
docker compose exec -T laravel php artisan db:seed --class=RealTwoFloorGarageSeeder --force
exit /b %errorlevel%

:seed_demo
docker compose exec -T laravel php artisan db:seed --class=SmartParkingTopologySeeder --force
exit /b %errorlevel%

:assets
where npm >nul 2>nul
if %errorlevel%==0 (
    pushd "%~dp0backend\laravel"
    if exist "package-lock.json" (
        call npm ci
    ) else (
        call npm install --no-package-lock
    )
    if errorlevel 1 (
        popd
        exit /b 1
    )
    call npm run build
    set "BUILD_ERR=%errorlevel%"
    popd
    exit /b %BUILD_ERR%
) else (
    docker run --rm -v "%~dp0backend\laravel:/app" -w /app node:20-alpine sh -c "if [ -f package-lock.json ]; then npm ci; else npm install --no-package-lock; fi && npm run build"
    exit /b %errorlevel%
)

:test
docker compose exec -T laravel composer test
exit /b %errorlevel%

:smoke
powershell -NoProfile -Command "try { $r1 = Invoke-WebRequest -Uri 'http://localhost:%WEB_PORT%/' -UseBasicParsing -TimeoutSec 10; Write-Host ('Web Laravel OK (HTTP ' + $r1.StatusCode + '): http://localhost:%WEB_PORT%/') -ForegroundColor Green } catch { Write-Host 'Web Laravel GAGAL di http://localhost:%WEB_PORT%/' -ForegroundColor Red; exit 1 }; try { $r2 = Invoke-WebRequest -Uri 'http://localhost:%PLANNER_PORT%/health' -UseBasicParsing -TimeoutSec 10; Write-Host ('Algorithm FastAPI OK (HTTP ' + $r2.StatusCode + '): http://localhost:%PLANNER_PORT%/health') -ForegroundColor Green } catch { Write-Host 'Algorithm FastAPI GAGAL di http://localhost:%PLANNER_PORT%/health' -ForegroundColor Red; exit 1 }"
exit /b %errorlevel%

:backup_db
if not exist "backups" mkdir "backups"
for /f %%I in ('powershell -NoProfile -Command "Get-Date -Format yyyyMMdd_HHmmss"') do set "TS=%%I"
set "BACKUP_FILE=backups\smart_parking_!TS!.sql"
docker compose exec -T postgres pg_dump -U "%PG_USER%" "%PG_DB%" > "!BACKUP_FILE!"
if errorlevel 1 (
    echo [ERROR] Backup database gagal.
    exit /b 1
)
echo Backup tersimpan di !BACKUP_FILE!
exit /b 0

:help
echo ========================================================
echo   SMART PARKING IOT - WINDOWS CLI HELPER
echo ========================================================
echo Penggunaan: smart-parking.bat ^<perintah^> [argumen]
echo.
echo   setup               Jalankan setup awal penuh (setup-smart-parking.bat)
echo   start               Build ^& nyalakan semua container Docker
echo   up                  Nyalakan container Docker tanpa rebuild
echo   stop                Matikan semua container Docker
echo   restart [service]   Restart semua atau satu service (mis. laravel)
echo   status              Lihat status container Docker
echo   logs [service]      Lihat log container (Ctrl+C untuk keluar)
echo   migrate             Jalankan migrasi database Laravel
echo   seed / seed-garage  Isi topologi 2 lantai (L1 A-H, L2 I-P, 32 sensor)
echo   seed-demo           Isi topologi demo lama
echo   assets              Build aset frontend Vite (npm lokal / Docker node)
echo   test                Jalankan unit/feature test Laravel
echo   smoke               Cek kesehatan Web (:%WEB_PORT%) ^& Planner (:%PLANNER_PORT%)
echo   backup-db           Backup database PostgreSQL ke folder backups\
echo.
echo Web default: http://localhost:%WEB_PORT%/  (Operator: /operator, Preview: /preview)
echo ========================================================
echo %cmdcmdline% | find /i "%~0" >nul && pause
endlocal
exit /b 0
