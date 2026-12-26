@echo off
setlocal
cd /d "%~dp0"
if "%~1"=="start" docker compose up -d --build
if "%~1"=="stop" docker compose down
if "%~1"=="restart" docker compose restart %~2
if "%~1"=="status" docker compose ps
if "%~1"=="logs" docker compose logs --tail=150 -f %~2
if "%~1"=="migrate" docker compose exec laravel php artisan migrate --force
if "%~1"=="seed" docker compose exec laravel php artisan db:seed --force
if "%~1"=="test" docker compose run --rm --no-deps laravel php artisan test
if "%~1"=="" echo Commands: start stop restart [service] status logs [service] migrate seed test
endlocal
