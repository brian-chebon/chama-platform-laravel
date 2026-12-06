# Deploying

The production stack is two images built from the root `Dockerfile` and run with `docker-compose.prod.yml` on one
Linux VM (SPEC §23).

| Image | What it is |
|---|---|
| `ghcr.io/brian-chebon/chama-platform-laravel/app` | PHP 8.4 php-fpm on Alpine with the code. Also runs the scheduler and Horizon (the queue workers). |
| `ghcr.io/brian-chebon/chama-platform-laravel/web` | nginx serving `public/` and passing PHP requests to `app:9000`. |

Both are built for `linux/amd64` and `linux/arm64`, so an Oracle Ampere (ARM) VM and an x86 VPS both work.

## How a release goes out

1. Every push to `main` publishes `edge` and `sha-<commit>` images (`.github/workflows/deploy.yml`).
2. Pushing a tag such as `v0.1.0` publishes `v0.1.0` and `latest`, then deploys over SSH:
   - copies `docker-compose.prod.yml` and `scripts/deploy.sh` to the server;
   - `deploy.sh v0.1.0` pulls the images, runs `php artisan migrate --force`, and restarts the stack;
   - it checks `/up` for up to a minute. If that fails, it starts the previous tag again and the job fails.

Rollback restores the images, not the database. Migrations must therefore work with the previous release too: add
columns and tables first, and remove old ones in a later release.

## One-time server setup

Hosting is not chosen yet. On whichever VM it is:

1. Install Docker Engine with the Compose plugin, and create a `deploy` user in the `docker` group.
2. Harden the host per SPEC §23: UFW (22/80/443), fail2ban, swap, unattended upgrades. TLS: terminate HTTPS in
   front of the `web` container (certbot with a host nginx or Caddy), or set `HTTP_PORT` and put a proxy in front.
   The proxy must pass WebSocket upgrades for live updates (Caddy does by default; a host nginx needs
   `proxy_set_header Upgrade $http_upgrade; proxy_set_header Connection "Upgrade";`). The `reverb` container answers
   at `/app/` behind the `web` container's nginx.
3. `sudo install -d -o deploy /opt/chama`, then copy `deploy/.env.production.example` to `/opt/chama/.env` and fill
   it in (`APP_KEY` from `php artisan key:generate --show`, long random database passwords).
4. If the GHCR packages are private, log in once on the server: `docker login ghcr.io` with a token that has
   `read:packages`. Public packages need no login.
5. After the first deploy, make the operator a super-admin so they can open `/horizon` (they also need 2FA turned on):
   `docker compose -f docker-compose.prod.yml exec app php artisan users:super-admin you@example.com`.

## GitHub settings for the deploy job

| Kind | Name | Value |
|---|---|---|
| Variable | `DEPLOY_HOST` | The server's hostname or IP. The deploy job is skipped while this is unset. |
| Variable | `DEPLOY_USER` | Optional, default `deploy`. |
| Variable | `DEPLOY_DIR` | Optional, default `/opt/chama`. |
| Secret | `DEPLOY_SSH_KEY` | A private key whose public half is in the deploy user's `authorized_keys`. |
| Secret | `DEPLOY_KNOWN_HOSTS` | The output of `ssh-keyscan <host>`, so the job verifies the server's identity. |

Put the secrets on a `production` environment, so you can require an approval before each deploy.

## The public demo server

The demo is its own deployment (ADR 0007). On that server only:

1. Set `DEMO_MODE=true` in `/opt/chama/.env`. `DEMO_PASSWORD` is optional; it defaults to `password` and is shown on the
   login page.
2. After the first deploy, seed it once:
   `docker compose -f docker-compose.prod.yml run --rm app php artisan demo:reset --force`.
3. From then on, the scheduler container runs `demo:reset` every night at 03:00 EAT.

Never set `DEMO_MODE=true` on a server with real groups: `demo:reset` wipes the whole database.

## Running the production images locally

```bash
docker build --target app -t chama/app:local .
docker build --target web -t chama/web:local .
cp deploy/.env.production.example deploy/.env   # fill in APP_KEY and passwords; APP_URL=http://localhost:8080
IMAGE_REGISTRY=chama IMAGE_TAG=local HTTP_PORT=8080 docker compose -f deploy/docker-compose.prod.yml up -d
curl -i http://localhost:8080/up
```
