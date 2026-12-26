# Smart Parking MVP Runbook

## Local startup

1. Copy `backend/laravel/.env.example` to `backend/laravel/.env` and set a unique `APP_KEY` plus non-default Reverb credentials.
2. Start the stack with `docker compose up -d --build`.
3. Run `docker compose exec laravel php artisan migrate --seed`.
4. Open the driver UI at `http://localhost:8000`; operator login is at `/login`.

## Telemetry contract

Publish to `smart-parking/{site}/sensors/{sensorCode}/telemetry`:

```json
{"event_id":"UUID","sensor_code":"OBS-L1-J1","status":"BLOCKED","blocked_edge_codes":["J1-RAMP"],"observed_at":"2026-11-08T00:00:00Z"}
```

Use `docker compose exec algorithm python simulator_mqtt.py` to publish the demo obstacle event. Each event ID must be unique. `BLOCKED` triggers rerouting only for route sessions containing a blocked edge.

## Validation

`sh scripts/verify-smart-parking.sh` is destructive because it runs `migrate:fresh --seed`. Use it only against disposable local/CI data. The CI workflow executes this script automatically after Python, Laravel, and Vite checks pass.

## Architecture boundary

Laravel/PostgreSQL owns topology, telemetry history, sessions, and revisions. FastAPI receives a point-in-time snapshot only. The legacy prototype in `algorithm/reference` is never used as production state.
