#!/usr/bin/env bash
# Deploys one image tag on the server: pull, migrate, restart, health-check, and roll back if /up fails.
#
#   deploy.sh v0.1.0
#
# Runs from the directory that holds docker-compose.prod.yml and .env (default /opt/chama).
# Migrations are not rolled back with the images, so every migration must work with the previous release too
# (expand first, contract in a later release).
set -euo pipefail

TAG="${1:?usage: deploy.sh <image-tag>}"
cd "${DEPLOY_DIR:-/opt/chama}"

COMPOSE=(docker compose -f docker-compose.prod.yml)
PREVIOUS="$(cat .deployed-tag 2>/dev/null || true)"
HEALTH_URL="http://127.0.0.1:${HTTP_PORT:-80}/up"

healthy() {
    for _ in $(seq 1 30); do
        if curl -fsS -o /dev/null "$HEALTH_URL"; then
            return 0
        fi
        sleep 2
    done
    return 1
}

echo "Deploying ${TAG} (previous: ${PREVIOUS:-none})"
export IMAGE_TAG="$TAG"

"${COMPOSE[@]}" pull app web
"${COMPOSE[@]}" up -d mysql redis
"${COMPOSE[@]}" run --rm app php artisan migrate --force
"${COMPOSE[@]}" up -d --remove-orphans

if healthy; then
    echo "$TAG" > .deployed-tag
    echo "Deployed ${TAG}"
    exit 0
fi

echo "Health check failed for ${TAG}" >&2
if [ -n "$PREVIOUS" ]; then
    echo "Rolling back to ${PREVIOUS}" >&2
    export IMAGE_TAG="$PREVIOUS"
    "${COMPOSE[@]}" up -d --remove-orphans
    if healthy; then
        echo "Rolled back to ${PREVIOUS}" >&2
    fi
fi
exit 1
