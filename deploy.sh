#!/usr/bin/env bash
# Один файл: выкладывает этот проект на сервер из .env и проверяет PHP.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")" && pwd)"
cd "$ROOT"

SCRIPT_NAME="$(basename "$0")"
ENV_FILE="$ROOT/.env"
REMOTE_DIR="/home/rel0ker/go-re"

if [[ ! -f "$ENV_FILE" ]]; then
  echo "Нет файла .env рядом со скриптом."
  exit 1
fi

ssh_login=""
ssh_password=""
ssh_host=""
while IFS='=' read -r key value || [[ -n "${key:-}" ]]; do
  key="$(echo "$key" | tr -d '[:space:]')"
  [[ -z "$key" || "$key" == \#* ]] && continue
  value="${value%$'\r'}"
  case "$key" in
    ssh_login) ssh_login="$value" ;;
    ssh_password) ssh_password="$value" ;;
    ssh_host) ssh_host="$value" ;;
  esac
done < "$ENV_FILE"

if [[ -z "$ssh_login" || -z "$ssh_password" || -z "$ssh_host" ]]; then
  echo "В .env нужны ssh_login, ssh_password и ssh_host."
  exit 1
fi

if ! command -v sshpass >/dev/null 2>&1; then
  echo "Нужен sshpass. На macOS: brew install hudochenkov/sshpass/sshpass"
  exit 1
fi
if ! command -v rsync >/dev/null 2>&1; then
  echo "Нужен rsync."
  exit 1
fi

export SSHPASS="$ssh_password"
SSH=(sshpass -e ssh -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null)
RSYNC_SSH="sshpass -e ssh -o StrictHostKeyChecking=no -o UserKnownHostsFile=/dev/null"

echo "→ $ssh_login@$ssh_host:$REMOTE_DIR"

rsync -az --human-readable \
  --exclude "$SCRIPT_NAME" \
  --exclude '.env' \
  --exclude '*.db' \
  --exclude 'data/' \
  --exclude 'logs/' \
  --exclude 'error.log' \
  --exclude 'php-server.log' \
  --exclude '.git/' \
  --exclude 'cdn-worker/' \
  --exclude '.DS_Store' \
  -e "$RSYNC_SSH" \
  "$ROOT/" "$ssh_login@$ssh_host:$REMOTE_DIR/"

echo "→ проверяю PHP на сервере"

"${SSH[@]}" "$ssh_login@$ssh_host" bash -s -- "$REMOTE_DIR" <<'REMOTE'
set -euo pipefail
dir="$1"
cd "$dir"
php -l functions.php
php -l index.php
php -l admin.php
php -l api.php
php -l og.php
php -l delay.php
php -l includes/og-editor.php
php -l includes/publish.php
php -l includes/publish-pages.php
php -l includes/publish-ui.php
php -l includes/markdown.php
# Подхватываем код без ребута, если крутится свой PHP-сервис
if systemctl --user is-active --quiet go-re-php.service 2>/dev/null; then
  systemctl --user restart go-re-php.service
  echo "перезапущен user-сервис go-re-php"
elif [[ -f /home/rel0ker/go-re-php.service ]] && command -v systemctl >/dev/null 2>&1; then
  if systemctl is-active --quiet go-re-php.service 2>/dev/null; then
    systemctl restart go-re-php.service
    echo "перезапущен go-re-php.service"
  fi
fi
REMOTE

echo "готово: https://go-re.ru/"
