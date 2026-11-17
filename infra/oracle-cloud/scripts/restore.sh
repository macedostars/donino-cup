#!/usr/bin/env bash
# Restauração verificada a partir de backups .sql.gz (com gzip -t e ON_ERROR_STOP=1)
set -euo pipefail

if [ "$#" -lt 2 ]; then
  echo "Uso: $0 <arquivo_mysql.sql.gz> <arquivo_postgres.sql.gz>"
  exit 1
fi

MYSQL_GZ="$1"
PG_GZ="$2"

for arq in "$MYSQL_GZ" "$PG_GZ"; do
  if [ ! -f "$arq" ] || [ ! -s "$arq" ]; then
    echo "ERRO: Arquivo de backup inexistente ou vazio: $arq" >&2
    exit 1
  fi
  echo "Verificando integridade gzip de $arq..."
  gzip -t "$arq"
done

echo "[1/2] Restaurando MariaDB/MySQL de $MYSQL_GZ..."
gunzip -c "$MYSQL_GZ" | docker exec -i polaris-mysql sh -c 'mysql -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"'

echo "[2/2] Restaurando PostgreSQL de $PG_GZ..."
gunzip -c "$PG_GZ" | docker exec -i polaris-postgres sh -c 'psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d "$POSTGRES_DB"'

echo "Restauração concluída com sucesso."
