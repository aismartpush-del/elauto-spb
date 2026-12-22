#!/usr/bin/env bash
# certbot --manual-cleanup-hook: удаляет файл проверки с хостинга.
set -uo pipefail
curl -sS --netrc-file "$HOME/.netrc" "ftp://${FTP_SERVER}/" \
  -Q "DELE ${FTP_DIR}.well-known/acme-challenge/${CERTBOT_TOKEN}" -o /dev/null || true
