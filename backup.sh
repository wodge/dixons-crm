#!/usr/bin/env bash
# Nightly backup of the database and uploaded files. Run as root from cron:
#   15 2 * * * /home/wodge/sites/dixons-crm/backup.sh >> /var/log/dixons-crm-backup.log 2>&1
# This keeps 14 days on the server. Copy backups/ off the server as well
# (encrypted) – a backup on the same disk isn't a backup.
set -euo pipefail
cd "$(dirname "$0")"
stamp=$(date +%F)
mkdir -p backups
chmod 700 backups

docker compose exec -T db sh -c 'mariadb-dump --single-transaction -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE"' \
  | gzip > "backups/db-$stamp.sql.gz"
tar czf "backups/files-$stamp.tgz" -C data private files

find backups -type f -mtime +14 -delete
echo "$(date -Is) backup ok: $(du -sh backups | cut -f1)"
