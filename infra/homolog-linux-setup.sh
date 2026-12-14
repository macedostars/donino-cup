#!/usr/bin/env bash
# Stars Polaris - Isolated Linux Homologation Environment Bootstrap (Order 46)
# Run inside WSL Ubuntu or an isolated staging VM. NEVER uses production secrets.
set -euo pipefail

echo "[1/5] Checking PHP 8.x & required extensions..."
php -v
php -m | grep -E 'curl|openssl|pdo_mysql|mbstring|json' || echo "Install php-curl php-mysql php-mbstring"

echo "[2/5] Checking MySQL service & isolated test schema..."
if command -v mysql >/dev/null 2>&1; then
  echo "MySQL client available. Create isolated DB: CREATE DATABASE IF NOT EXISTS polaris_homolog CHARACTER SET utf8mb4;"
  echo "Load schemas: mysql polaris_homolog < schema.sql"
else
  echo "Install mysql-server / mariadb-server for isolated DB tests."
fi

echo "[3/5] Checking Node.js & Socket.IO (Games / Live Location)..."
node -v || echo "Install Node.js 20+ LTS"

echo "[4/5] Checking Python 3 & Blender (Studio 3D / GLB pipeline)..."
python3 --version || true
command -v blender >/dev/null 2>&1 && blender --version || echo "Install blender (headless) for GLB pipeline tests."

echo "[5/5] Staging non-production test env template (.env.example)..."
test -f .env.example && echo ".env.example present (populate test/sandbox keys only in /etc/polaris-homolog/.env)."
