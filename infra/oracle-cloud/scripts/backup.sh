#!/usr/bin/env bash
# Backup automatizado e verificável (MariaDB/MySQL + PostgreSQL + polaris-secrets + media_data)
set -euo pipefail

BACKUP_DIR="${BACKUP_DIR:-/opt/stars-polaris/backups}"
POLARIS_SECRETS_HOST_DIR="${POLARIS_SECRETS_HOST_DIR:-/opt/stars-polaris/secrets}"
STAMP="$(date +%Y%m%d_%H%M%S)"
mkdir -p "$BACKUP_DIR"
chmod 700 "$BACKUP_DIR"

MYSQL_DUMP="$BACKUP_DIR/mysql_${STAMP}.sql.gz"
PG_DUMP="$BACKUP_DIR/postgres_${STAMP}.sql.gz"
SECRETS_TAR="$BACKUP_DIR/secrets_${STAMP}.tar.gz"
MEDIA_TAR="$BACKUP_DIR/media_${STAMP}.tar.gz"

echo "[1/4] Gerando dump MariaDB/MySQL..."
docker exec polaris-mysql sh -c 'mysqldump -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" --single-transaction "$MARIADB_DATABASE"' \
  | gzip > "$MYSQL_DUMP"
gzip -t "$MYSQL_DUMP"
test -s "$MYSQL_DUMP"
chmod 600 "$MYSQL_DUMP"

echo "[2/4] Gerando dump PostgreSQL..."
docker exec polaris-postgres sh -c 'pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB"' \
  | gzip > "$PG_DUMP"
gzip -t "$PG_DUMP"
test -s "$PG_DUMP"
chmod 600 "$PG_DUMP"

echo "[3/4] Compactando estado de polaris-secrets (excluindo config.php e backups/)..."
if [ -d "$POLARIS_SECRETS_HOST_DIR" ]; then
  tar -czf "$SECRETS_TAR" --exclude="config.php" --exclude="backups" -C "$POLARIS_SECRETS_HOST_DIR" .
  gzip -t "$SECRETS_TAR"
  chmod 600 "$SECRETS_TAR"
fi

echo "[4/4] Compactando volume media_data..."
if docker ps --format '{{.Names}}' | grep -qx 'polaris-php'; then
  docker exec polaris-php tar -czf - -C /var/www/html imagens-geradas 2>/dev/null > "$MEDIA_TAR" || true
  if [ -s "$MEDIA_TAR" ]; then
    gzip -t "$MEDIA_TAR"
    chmod 600 "$MEDIA_TAR"
  else
    rm -f "$MEDIA_TAR"
  fi
fi

# Só rotaciona backups antigos (> 14 dias) após confirmar integridade dos novos dumps
find "$BACKUP_DIR" -type f \( -name "*.sql.gz" -o -name "*.tar.gz" \) -mtime +14 -delete
ls -lh "$BACKUP_DIR"/*_"$STAMP".*
