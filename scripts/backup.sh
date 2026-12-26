#!/usr/bin/env bash
set -Eeuo pipefail
ROOT="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd -P)"; cd "$ROOT"
DEST="${BACKUP_DIR:-$ROOT/backups}/$(date +%Y%m%d-%H%M%S)"; mkdir -p "$DEST"
docker compose -f docker-compose.prod.yml exec -T postgres pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB" > "$DEST/postgres.sql"
docker compose -f docker-compose.prod.yml cp emqx:/opt/emqx/data "$DEST/emqx-data"
echo "Backup written to $DEST"
