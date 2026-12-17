#!/usr/bin/env bash
# Deploy the latest code and config. Run on the server: ./deploy.sh
set -euo pipefail
cd "$(dirname "$0")"

git pull --ff-only
docker compose build web
docker compose up -d
# updb, config import, cache rebuild and deploy hooks, in the right order.
docker compose exec -T web drush deploy -y
echo "Deployed $(git log -1 --format='%h %s')"
