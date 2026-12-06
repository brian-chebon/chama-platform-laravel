# Setup: tools, accounts and configuration

## 1. Tools

| Tool | Why | Check |
|---|---|---|
| Docker Engine + Compose v2 | Sail (dev), production image, wp-env | `docker compose version` |
| PHP 8.4+ and Composer 2 | Artisan/Composer outside containers (or run everything through Sail) | `php -v`, `composer -V` |
| Node 22 LTS + npm | Vite+, React, Oxlint, the WordPress block build | `node -v` |
| Git with commit signing | Signed commits | `git config --local --get commit.gpgsign` |
| Python 3.12+ and `uv` (or pipx) | `services/transcriber` | `python3 --version` |
| Terraform 1.x (or OpenTofu) and AWS CLI v2 | `infra/terraform` | `terraform -version`, `aws --version` |
| cloudflared | Public HTTPS tunnel for M-Pesa callbacks in dev | `cloudflared --version` |
| Stripe CLI | Forward Stripe webhooks locally | `stripe --version` |
| k6 | Load tests | `k6 version` |
| VS Code + Claude Code | Editor and agent (see `.vscode/extensions.json`) | |

**Installing PHP and Composer:**
- Use the one-line installer from the Laravel docs (php.new), or apt with the ondrej/php PPA.
- Or skip a local PHP entirely: the first `composer create-project` can run in a `composer` Docker container, and
  everything after that runs in Sail.

## 2. Accounts (all have free or test tiers)

| Service | What you need | Notes |
|---|---|---|
| GitHub | Public repo; Actions; GHCR | Actions minutes are free on public repos |
| Safaricom Daraja (developer.safaricom.co.ke) | A sandbox app: consumer key/secret, test shortcode and passkey | Callbacks need public HTTPS |
| Africa's Talking | Sandbox app and API key (username `sandbox`) | Sandbox SMS shows in the AT simulator, not on real phones |
| Stripe | Test-mode keys and a webhook secret | Test mode only |
| Firebase | Service-account JSON for FCM HTTP v1 | Same project as the Flutter app |
| AWS | A budget alarm (do this first), then S3, SQS, Lambda and SES | SES starts in sandbox mode (verified addresses only) |
| Anthropic Console | API key with a monthly spend limit | For §20 |
| Speech-to-text provider | API key | Chosen in Phase 4; must support Kiswahili |
| Sentry, Grafana Cloud | DSNs and an OTLP endpoint/token | Free tiers |
| Hosting | One always-on Linux VM, plus a domain or free subdomain | HTTPS is required for M-Pesa callbacks and the app's privacy-policy URL |

## 3. Environment variables (`.env.example` must list all of them)

- **Laravel:** `APP_*`, `DB_*`, `REDIS_*`.
- **Drivers:** `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `BROADCAST_CONNECTION=reverb`.
- **Reverb:** `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET`; `REVERB_HOST`, `REVERB_PORT`, `REVERB_SCHEME` (where
  the app sends events: `reverb:8080` over http under Sail and in production); `REVERB_PUBLIC_HOST`, `REVERB_PUBLIC_PORT`,
  `REVERB_PUBLIC_SCHEME` (where browsers and phones connect: `localhost:8080` under Sail, `<domain>:443` https in
  production). `php artisan reverb:install` writes a fresh key and secret.
- **M-Pesa:**
  - `MPESA_DRIVER` (fake|daraja) and `MPESA_ENV` (sandbox|production).
  - `MPESA_CONSUMER_KEY`, `MPESA_CONSUMER_SECRET`, `MPESA_SHORTCODE` and `MPESA_PASSKEY`: the platform's sandbox test
    app only.
  - `MPESA_CALLBACK_BASE_URL` and `MPESA_CALLBACK_SECRET` (`openssl rand -hex 32`).
  - `MPESA_CALLBACK_IPS` (optional allowlist), `MPESA_QUERY_AFTER` (seconds, default 90), and
    `MPESA_FAKE_COMPLETE_AFTER` (the demo's fake payments).
- **SMS:** `AT_USERNAME`, `AT_API_KEY`, `AT_SENDER_ID`.
- **Stripe:** `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`.
- **Firebase:** `FIREBASE_CREDENTIALS` (path to the service-account JSON, outside the repo).
- **AWS:** `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_SQS_TRANSCRIBE_QUEUE`. Locally use an AWS profile; in CI and
  production use roles.
- **Mail:** `MAIL_MAILER` (smtp locally, ses in production).
- **AI and transcription:** `AI_DRIVER` (`fake` by default: no key, no cost), `ANTHROPIC_API_KEY`, `AI_MODEL`,
  `AI_EFFORT`, `AI_MONTHLY_TOKEN_CAP` (per group), `TRANSCRIPT_WEBHOOK_SECRET`. AI is off for each group until
  `php artisan ai:switch <group-slug> on` (ADR 0014).
- **Observability:** `SENTRY_LARAVEL_DSN`, `VITE_SENTRY_DSN`, `OTEL_EXPORTER_OTLP_ENDPOINT`, `OTEL_EXPORTER_OTLP_HEADERS`.

The platform-wide sandbox credentials live in `.env`. Each group's own M-Pesa credentials live in the database under
encrypted casts.

## 4. Local development

- **Start the stack:** `./vendor/bin/sail up -d`, then `sail artisan migrate --seed`, then `sail npm run dev`.
- **Local services:** Mailpit at `:8025`, Horizon at `/horizon`, Reverb in the `reverb` Sail service on `:8080` (`sail up -d` starts it).
- **M-Pesa callbacks:**
  1. Run `cloudflared tunnel --url http://localhost:80`.
  2. Put the printed `https://….trycloudflare.com` URL in `MPESA_CALLBACK_BASE_URL`, and set `MPESA_DRIVER=daraja`
     with the sandbox app's key, secret, test shortcode and passkey.
  3. Set `MPESA_C2B_GROUP` to a group's slug, then register the C2B URLs with
     `sail artisan mpesa:register-c2b <slug>`. In the sandbox, register again before each simulation, and simulate a
     paybill payment on the Daraja portal with a member number as the account number.
- **Stripe webhooks:** `stripe listen --forward-to localhost/stripe/webhook`.
- **Flutter app on the Android emulator:** it reaches this machine at `10.0.2.2`. A real phone needs the tunnel URL.

## 5. Connecting to GitHub (first push)

1. On GitHub, create an **empty** public repository: no README, .gitignore or licence.
2. In this folder, `git config --local --list` should show the owner's email and `commit.gpgsign=true`. This folder is
   already a git repo with the repo-local identity set, so don't clone over it.
3. `git remote add origin git@github.com:<github-user>/chama-platform-laravel.git`
4. Make the first commit, signed and with sign-off, then run `git push -u origin main`.
5. On GitHub:
   - Protect `main` (require a PR and green CI).
   - Turn on Dependabot alerts and secret scanning.
   - Add the Actions secrets from §6.

## 6. CI/CD secrets

- **Deploy:** `DEPLOY_HOST`, `DEPLOY_USER`, `DEPLOY_SSH_KEY`, and `PRODUCTION_ENV` (base64 of the production `.env`).
- **AWS:** `AWS_ROLE_ARN` (GitHub OIDC to an IAM role; no access keys stored).
- **Observability:** `SENTRY_AUTH_TOKEN` (source maps).
- **Coverage:** `CODECOV_TOKEN` (optional).
- **Not needed:** GHCR uses the built-in `GITHUB_TOKEN`.

## 7. Running costs (demo scale)

- **Free:** Daraja sandbox, Africa's Talking sandbox, Stripe test mode, Firebase (Spark), Sentry and Grafana free tiers,
  and GitHub Actions on public repos.
- **AWS:** about $0–2/month at demo volume. Set a $5 budget alarm before creating anything.
- **VM:** $0 on Oracle Always Free (needs a card for a small authorisation hold; ARM capacity is sometimes out of stock),
  or about $5/month on a VPS.
- **Domain:** about KES 1,000–1,500 a year for `.co.ke` (optional; a free subdomain works).
- **Claude API and speech-to-text:** pay as you go, a few dollars at demo volume. Set spend limits in both consoles.
