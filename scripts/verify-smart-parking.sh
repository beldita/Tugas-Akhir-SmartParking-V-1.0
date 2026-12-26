#!/usr/bin/env sh
set -eu

[ "${SMART_PARKING_E2E:-}" = "1" ] || { echo "Set SMART_PARKING_E2E=1 for destructive E2E validation." >&2; exit 2; }

docker compose up -d postgres redis emqx algorithm laravel nginx mqtt-consumer reverb
docker compose exec -T laravel sh -lc 'cp .env.example .env && php artisan key:generate --force && php artisan migrate:fresh --seed --force'
curl --fail http://localhost:8001/health
curl --fail -X POST http://localhost:8000/api/parking-sessions -H 'Content-Type: application/json' -d '{"vehicle_type":"CAR","length_m":4.5,"width_m":2}'
curl --fail -X POST http://localhost:8000/api/telemetry/sensors -H 'Content-Type: application/json' -d '{"event_id":"11111111-1111-4111-8111-111111111111","sensor_code":"OBS-L1-J1","status":"BLOCKED","blocked_edge_codes":["J1-RAMP"],"observed_at":"2026-11-08T00:00:00Z"}'
docker compose exec -T laravel php artisan tinker --execute="if (DB::table('sensor_events')->count() !== 1 || DB::table('route_sessions')->count() !== 1 || DB::table('route_revisions')->count() < 1) exit(1);"
