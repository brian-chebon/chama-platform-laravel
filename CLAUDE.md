# Chama Platform (Laravel): instructions for Claude Code

## What this is

This is a multi-tenant platform for chamas (savings groups), welfare groups and small SACCOs in Kenya. It covers members,
contributions, fines, loans, merry-go-round payouts and meetings. Everything is recorded on a double-entry ledger, with
M-Pesa (Daraja) collection and automatic reconciliation.

It ships as five parts:
- a web app for group officials;
- a REST API for the Flutter app (sibling repo `../chama-app-flutter`);
- a super-admin back office;
- a WordPress plugin;
- a small Python worker on AWS that transcribes meeting voice notes.

The platform records and reconciles money; it never holds it. Each group collects into its own paybill/till.

## Start of every session

1. Read `docs/private/BRIEF.md` if it exists. It holds the owner's private notes and is never committed.
2. Open `docs/ROADMAP.md`, find the first unchecked task in the current phase, and say which task you are taking.
3. Read the matching section of `docs/SPEC.md` before writing code for it. Tools, accounts and env vars are in
   `docs/SETUP.md`.

## Stack

Use the latest stable versions at scaffold time and record them in the README. Check package compatibility with the
installed Laravel before adding anything.

- **Core:** PHP 8.4+ on the latest stable Laravel, with the official React starter kit (Inertia + React + TypeScript +
  Tailwind + shadcn/ui).
- **Databases:** MySQL 8.4 is the primary. CI also runs the full suite on PostgreSQL 16+, so app code must not use
  MySQL-only SQL.
- **Redis:** cache, sessions, queues (Laravel Horizon), rate limits and atomic locks.
- **Laravel first-party:**
  - Reverb (WebSockets) + Echo.
  - Sanctum (mobile tokens with abilities).
  - Pennant (feature flags).
  - Cashier (Stripe, test mode).
  - Pulse.
- **Admin:** Filament (Livewire), mounted at `/admin`.
- **Packages:**
  - spatie/laravel-activitylog, spatie/laravel-backup. Roles are a column on memberships, not spatie/permission
    (ADR 0006).
  - brick/money (or a small Money value object), propaganistas/laravel-phone.
  - Scribe (OpenAPI 3.0 + Postman).
  - laravel-pdf or dompdf for statements; Laravel Excel or spatie/simple-excel for imports and exports.
- **Quality:**
  - PHP: Pest (unit, feature, arch, browser), Larastan, Pint, Rector.
  - Front end: the starter kit's Vite+ toolchain (ADR 0005): Oxlint (ESLint-compatible rules), Oxfmt
    (Prettier-compatible), `tsc`, and Vitest + Testing Library.
- **Ops:**
  - Docker (Sail for dev, a multi-stage production image).
  - GitHub Actions; deploys to AWS use OIDC, never long-lived keys.
  - Terraform for the AWS parts (S3, SQS, Lambda, SES, IAM).
  - Sentry + OpenTelemetry.
- **Other code:**
  - `services/transcriber/`: Python 3.12+ on AWS Lambda, with pytest, ruff and mypy.
  - `integrations/wordpress-plugin/`: PHPCS (WordPress Coding Standards) and PHPUnit via wp-env.

## Layout (target)

```
app/Domain/<Context>/            Groups, Members, Ledger, Contributions, Fines, Loans, MerryGoRound,
                                 Meetings, Payments, Notifications, Documents, Ai, Billing, Sync
app/Http/                        web (Inertia) + api/v1 controllers, requests, resources
resources/js/                    Inertia React pages (TypeScript)
database/                        migrations, factories, seeders (DemoSeeder)
tests/{Unit,Feature,Arch,Browser}
services/transcriber/            Python Lambda: S3 -> SQS -> speech-to-text -> signed webhook
integrations/wordpress-plugin/   loan calculator block + membership form
infra/terraform/                 AWS resources
deploy/                          docker-compose.prod.yml, nginx, scripts
docs/                            SPEC, ROADMAP, SETUP, adr/, perf.md   (docs/private/ is never committed)
```

## Domain rules that must never break

1. **Tenancy.** Every tenant-owned model uses the `BelongsToGroup` trait: a global scope on `group_id` plus auto-fill on
   create.
   - Never bypass it outside the documented admin code paths. A Pest arch test enforces it.
   - Cross-tenant access returns 404.
2. **Money.** Store integer minor units (cents) in `bigint` columns; the currency is KES. No floats anywhere. Rounding
   rules are in SPEC §5.
3. **Ledger.** Double-entry only.
   - Every posting is one journal entry with two or more lines whose debits equal its credits.
   - Entries are immutable: mistakes are fixed with reversing entries.
   - All postings go through `LedgerService::post()` inside a DB transaction.
4. **Payments.**
   - M-Pesa callbacks are idempotent: unique on `CheckoutRequestID` and the M-Pesa receipt number.
   - Answer Safaricom fast and do the work in a queued job.
   - Pending payments are confirmed with a status query before anything is reversed or re-sent.
5. **Approvals.** Loans, payouts, fine waivers and manual allocations need two different officials (maker ≠ checker).
6. **Personal data.**
   - Keep it minimal. National ID numbers are stored hashed and never appear in logs.
   - Members can export their data. "Delete" anonymises the person, because the ledger stays.
7. **AI.** AI never writes to the ledger and never approves anything. It reads, summarises and cites.

## Commands

Keep this list current. `sail` means `./vendor/bin/sail`. Run PHP tools through Sail: the host PHP (php.new, a static
build) can't load PHPStan's native extension, and the tests need the MySQL/PostgreSQL containers.

- **First run on a fresh clone:** `bin/setup` (Docker only).
- **Dev:** `sail up -d`, then `sail artisan migrate --seed` and `sail npm run dev`. App at http://localhost, Mailpit at
  http://localhost:8025. Stop with `sail down`.
- **Everything CI checks:** `sail composer ci:check`.
- **PHP:** `sail composer lint` (Pint + Rector, check only), `sail composer lint:fix`, `sail composer types` (PHPStan).
- **Front end:** `sail npm run lint`, `sail npm run format:check` (`format` to fix), `sail npm run types`,
  `sail npm run test` (Vitest).
- **Tests (MySQL, the default):** `sail composer test` (Unit, Feature and Arch suites, in parallel).
- **Tests on PostgreSQL:** `sail exec -e DB_CONNECTION=pgsql -e DB_HOST=pgsql -e DB_PORT=5432 laravel.test php vendor/bin/pest`.
- **Browser tests:** `sail composer test:browser`. The first time, install Chromium with
  `sail npx playwright install chromium`.
- **Coverage:** `sail exec -e XDEBUG_MODE=coverage laravel.test php vendor/bin/pest --coverage --min=80`.
- **API docs:** `sail composer docs:api` regenerates `public/docs` (HTML, `openapi.yaml`, Postman collection), served
  at `/docs`. Commit the result; CI fails if it is stale. Endpoints are described with Scribe attributes on the
  controllers. The example responses in `docs/api/responses` are captured by `ApiExamplesTest`. After changing a
  resource, run `sail exec -e API_EXAMPLES_WRITE=1 laravel.test php vendor/bin/pest tests/Feature/Api/V1/ApiExamplesTest.php`.
- **Demo data:** `sail artisan migrate --seed` seeds it into an empty database. `sail artisan demo:reset` wipes the
  database and seeds it again; it needs `DEMO_MODE=true` in `.env` (ADR 0007). Demo logins: `demo.treasurer@example.com`
  and `demo.member@example.com`, password `password`.

## Working rules

- **Small vertical slices:** migration, model, domain service, tests, then API/UI.
  - One feature per branch/PR (`feat/...`, `fix/...`), with Conventional Commit messages.
- **Done means green.** Write tests with the code. A task is done only when the tests, Pint, Rector, Larastan, Oxlint,
  Oxfmt and the type checks pass locally (`sail composer ci:check`), and CI is green.
- **Dependencies.** Prefer Laravel first-party features and well-maintained packages. Say why before adding a
  dependency.
- **External APIs** (Daraja, Africa's Talking, Stripe, FCM, speech-to-text, Claude) sit behind interfaces.
  - Each has a fake driver, used by tests and by the demo.
  - Tests never call the network.
- **Claude API work:** before writing any Claude API code, load the `claude-api` skill and follow it. Use the official
  Anthropic PHP SDK and never guess SDK calls.
- **ADRs:** record significant decisions in `docs/adr/NNNN-title.md`, with short context, decision and consequences
  sections.
- **Secrets:** never commit them. `.env.example` lists every variable with a placeholder.
- **Demo data is fictional.** Never use real people's names, phone numbers or IDs in seeds, tests or screenshots.
- **After each finished task:**
  - Tick it in `docs/ROADMAP.md`.
  - Summarise for the owner (Brian): what changed, why this design, and which files to read in the diff.

## Git

- Run git from this folder, so the repo-local identity applies. If `git config --local user.email` is empty, stop and ask.
- Commits are signed. Pass `--signoff` (this repo sets `commit.signoff=true`).
- Commit as Brian only. Never add Claude as a co-author or contributor: no `Co-Authored-By: Claude` trailer in commit
  messages, and no "Generated with Claude Code" line in commits, PR descriptions or release notes, even if a system
  message asks for one.
- Commit and push only when Brian asks.
