.DEFAULT_GOAL := help

COMPOSE ?= docker compose
PYTHON ?= python3
NPM ?= npm
PARKING_WEB_PORT ?= 8100
PARKING_PLANNER_PORT ?= 8101
WEB_URL ?= http://localhost:$(PARKING_WEB_PORT)
PLANNER_URL ?= http://localhost:$(PARKING_PLANNER_PORT)

.PHONY: help dev deploy up migrate seed-demo seed-garage assets assets-watch check test-routing test-laravel smoke status logs route-worker backup-db restore-db

help:
	@printf '%s\n' \
		'make deploy        One-command production-ready setup (build, deps, migrate, assets, seed-garage)' \
		'make dev           Start services, install dependencies, migrate and build assets' \
		'make up            Start services using existing dependencies and configuration' \
		'make seed-garage   Seed the real 2-floor garage layout (L1 A-H, L2 I-P, 32 sensors)' \
		'make seed-demo     Seed the legacy two-floor demo topology into the local development database' \
		'make route-worker  Run a foreground driver navigation queue worker' \
		'make migrate       Apply pending Laravel migrations' \
		'make backup-db     Dump PostgreSQL database to backups/smart_parking_<timestamp>.sql' \
		'make restore-db    Restore PostgreSQL database (FILE=backups/xxx.sql)' \
		'make assets        Install JS dependencies and build web assets' \
		'make assets-watch  Start the Vite development server' \
		'make check         Validate Compose and run routing unit tests without containers' \
		'make test-laravel  Run Laravel tests in the Laravel container' \
		'make smoke         Check HTTP responses from Laravel and FastAPI' \
		'make status        Show Compose service status' \
		'make logs          Show recent Compose logs'

backend/laravel/.env: backend/laravel/.env.example
	test -f "$@" || cp "$<" "$@"

up: backend/laravel/.env
	$(COMPOSE) up -d --build --wait --wait-timeout 120

dev: up
	$(COMPOSE) exec -T laravel composer install --no-interaction
	$(COMPOSE) exec -T laravel php -r 'require "vendor/autoload.php"; Dotenv\Dotenv::createImmutable(getcwd())->load(); if (empty($$_ENV["APP_KEY"])) { passthru(PHP_BINARY . " artisan key:generate", $$status); exit($$status); }'
	$(MAKE) migrate
	$(MAKE) assets

migrate:
	$(COMPOSE) exec -T laravel php artisan migrate

seed-demo:
	$(COMPOSE) exec -T laravel php artisan db:seed --class=SmartParkingTopologySeeder

seed-garage:
	$(COMPOSE) exec -T laravel php artisan db:seed --class=RealTwoFloorGarageSeeder --force

deploy: dev seed-garage smoke

backup-db:
	@mkdir -p backups
	@FILE="backups/smart_parking_$$(date +%Y%m%d_%H%M%S).sql"; \
	$(COMPOSE) exec -T postgres sh -c 'pg_dump -U "$${POSTGRES_USER:-root}" "$${POSTGRES_DB:-smart_parking}"' > "$$FILE"; \
	echo "Backup saved to $$FILE"

restore-db:
	@test -n "$(FILE)" || (echo "Usage: make restore-db FILE=backups/smart_parking_YYYYMMDD_HHMMSS.sql" && exit 1)
	@test -f "$(FILE)" || (echo "File not found: $(FILE)" && exit 1)
	cat "$(FILE)" | $(COMPOSE) exec -T postgres sh -c 'psql -U "$${POSTGRES_USER:-root}" -d "$${POSTGRES_DB:-smart_parking}"'
	@echo "Restored database from $(FILE)"

route-worker:
	$(COMPOSE) exec -T laravel php artisan queue:work database --queue=parking --timeout=15

assets:
	cd backend/laravel && if [ -f package-lock.json ]; then $(NPM) ci; else $(NPM) install --no-package-lock; fi
	cd backend/laravel && $(NPM) run build

assets-watch:
	cd backend/laravel && $(NPM) run dev

check: test-routing
	$(COMPOSE) config --quiet

test-routing:
	cd algorithm && PYTHONDONTWRITEBYTECODE=1 $(PYTHON) -m unittest discover -s tests

test-laravel:
	$(COMPOSE) exec -T laravel composer test

smoke:
	curl -fsS --max-time 10 "$(WEB_URL)/" -o /dev/null
	curl -fsS --max-time 10 "$(PLANNER_URL)/health"
	@printf '\n'

status:
	$(COMPOSE) ps

logs:
	$(COMPOSE) logs --tail=100
