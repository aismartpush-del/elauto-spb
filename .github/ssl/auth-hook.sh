#!/usr/bin/env bash
# certbot --manual-auth-hook: кладёт файл проверки Let's Encrypt на хостинг по FTP.
set -euo pipefail
printf '%s' "$CERTBOT_VALIDATION" > "/tmp/$CERTBOT_TOKEN"
curl -sS --ftp-create-dirs --netrc-file "$HOME/.netrc" \
  -T "/tmp/$CERTBOT_TOKEN" \
  "ftp://${FTP_SERVER}/${FTP_DIR}.well-known/acme-challenge/${CERTBOT_TOKEN}"
# даём серверу пару секунд
sleep 3
