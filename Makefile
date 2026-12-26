.DEFAULT_GOAL := help
.PHONY: help dev dev-down dev-status dev-logs build start stop restart status logs migrate seed test lint preprod-up preprod-down prod-up prod-down backup
help:
	@echo "make dev|dev-down|dev-status|dev-logs SERVICE=laravel|build|start|stop|restart|status|logs|migrate|seed|test|lint|preprod-up|preprod-down|prod-up|prod-down|backup"
dev:
	@test -f backend/laravel/.env || cp backend/laravel/.env.example backend/laravel/.env
	docker compose up -d --build
	docker compose exec laravel sh -lc 'mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache && chmod -R a+rwX storage bootstrap/cache'
	docker compose exec laravel sh -lc 'grep -q "^APP_KEY=base64:" .env || php artisan key:generate --force'
	docker compose exec laravel php artisan migrate --force
dev-down:
	docker compose down
dev-status:
	docker compose ps
dev-logs:
	docker compose logs --tail=150 -f $(SERVICE)
build:
	docker compose build
start:
	docker compose up -d --build
stop:
	docker compose down
restart:
	docker compose restart $(SERVICE)
status:
	docker compose ps
logs:
	docker compose logs --tail=150 -f $(SERVICE)
migrate:
	docker compose exec laravel php artisan migrate --force
seed:
	docker compose exec laravel php artisan db:seed --force
test:
	docker compose run --rm --no-deps laravel php artisan test
lint:
	docker compose run --rm --no-deps laravel vendor/bin/pint --test
preprod-up:
	docker compose --env-file .env.preproduction -f docker-compose.preprod.yml up -d --build
preprod-down:
	docker compose --env-file .env.preproduction -f docker-compose.preprod.yml down
prod-up:
	docker compose --env-file .env.production -f docker-compose.prod.yml pull
	docker compose --env-file .env.production -f docker-compose.prod.yml up -d
prod-down:
	docker compose --env-file .env.production -f docker-compose.prod.yml down
backup:
	POSTGRES_USER=$${POSTGRES_USER:?set in environment} POSTGRES_DB=$${POSTGRES_DB:?set in environment} ./scripts/backup.sh
