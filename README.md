# Chama Platform

[![CI](https://github.com/brian-chebon/chama-platform-laravel/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/brian-chebon/chama-platform-laravel/actions/workflows/ci.yml)
[![Images](https://github.com/brian-chebon/chama-platform-laravel/actions/workflows/deploy.yml/badge.svg?branch=main)](https://github.com/brian-chebon/chama-platform-laravel/actions/workflows/deploy.yml)
[![Release](https://img.shields.io/github/v/release/brian-chebon/chama-platform-laravel)](https://github.com/brian-chebon/chama-platform-laravel/releases/latest)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

A multi-tenant platform for chamas (savings groups), welfare groups and small SACCOs in Kenya. It keeps a group's
members, contributions and arrears on a double-entry ledger, and gives officials a web app and members a mobile app
(Flutter, separate repo). Members pay by M-Pesa Express or straight to the group's paybill, and loans, fines, meetings
and the merry-go-round run on the same books.

The platform records and reconciles money; it never holds it. Each group collects into its own paybill or till.

> **Version 1.0.** The whole platform runs locally with one command (below), on four fictional groups with two years
> of history. It isn't hosted; the companion app's [web demo](https://brian-chebon.github.io/chama-app-flutter/) shows
> the member's side in a browser. [CHANGELOG.md](CHANGELOG.md) lists what 1.0 does.

| Overview for officials | Group home (treasurer) |
|---|---|
| ![Overview: cash today, contributions by month, arrears and the loan book](docs/images/overview.png) | ![Group home](docs/images/group-home.png) |
| **Contributions and the record-cash form** | **Loans** |
| ![Contributions](docs/images/contributions.png) | ![Loans](docs/images/loans.png) |
| **Reports** | **Sign-in, with the demo logins** |
| ![Reports](docs/images/reports.png) | ![Sign-in page](docs/images/login.png) |

Every name and amount in these screenshots is fictional demo data.

## What works today

- **Groups and tenancy.** Every group is a tenant. A record from another group is a 404, enforced by a global scope
  that fails closed and by an architecture test ([ADR 0002](docs/adr/0002-single-database-tenancy.md)).
- **Members and roles.** Officials invite members by phone. Roles are member, treasurer, secretary and chairperson
  ([ADR 0006](docs/adr/0006-roles-as-a-membership-column.md)). Officials must turn on two-factor sign-in to use the web app.
  Members add their own email, which counts only once they open the link sent to it.
- **Ledger.** Contributions post to an immutable double-entry ledger in integer cents. Mistakes are reversed, never
  edited. A nightly `ledger:verify` checks every group's books ([ADR 0003](docs/adr/0003-money-as-integer-cents.md),
  [ADR 0004](docs/adr/0004-double-entry-ledger-cash-basis.md)).
- **Contributions.** Schedules, periods and arrears. The treasurer records cash on the web or offline in the app, and
  a double submit or a retried sync counts the money once.
- **Statements.** Each member's statement as JSON or a PDF, in English or Kiswahili.
- **Web app.** Inertia + React: group switcher, group home, members, a members × periods contributions grid, and an
  English/Kiswahili switch.
- **REST API v1** for the app: sign-in with a code by SMS, 30-day device tokens, offline sync (push with idempotency
  keys, pull with a cursor and tombstones), and RFC 9457 errors. Docs at `/docs`, with the
  [OpenAPI file](public/docs/openapi.yaml) committed.
- **Demo.** Four fictional groups with two years of history, rebuilt every night in demo mode
  ([ADR 0007](docs/adr/0007-demo-is-its-own-deployment.md)).
- **M-Pesa.** Members pay contributions, fines and loan repayments by M-Pesa Express (STK Push) from the app:
  - Safaricom's callbacks are stored, then settled by a queued job: idempotent, and posted to the ledger.
  - A status query covers late callbacks.
  - Members can also pay the group's paybill or till directly (C2B). A member number is counted as their contribution
    at once; anything unclear waits in a suspense account until two officials allocate it
    ([ADR 0010](docs/adr/0010-c2b-payments-and-suspense.md)).
  - The demo uses a fake gateway, so no real money moves.
- **Reconciliation.** A nightly run (and "Check now") compares M-Pesa with the books and raises six kinds of issue,
  which two officials close ([ADR 0011](docs/adr/0011-reconciliation-issues.md)). Prompts take an `Idempotency-Key`,
  so a retry never rings the phone twice.
- **Fines and approvals.** Fine rules, a daily job that fines late contributions (idempotent per rule, member and
  period), absence and late-arrival fines when a meeting closes, part payments, and waivers that need two different
  officials ([ADR 0009](docs/adr/0009-two-official-approvals.md)).
- **Loans and merry-go-round.** Products, eligibility with guarantors, two-official approval, flat and reducing
  schedules checked against shared test vectors, repayments and penalties. A loan 90 days late can be marked defaulted
  and written off by two officials, with the guarantors' pledges taken from their savings first and the rest booked
  as a loss (guarantors are told). Merry-go-round cycles with swaps and two-official payouts.
- **Meetings.** Scheduling, attendance (offline in the app too), closing with fines, minutes from draft to published,
  and a live board on the day.
- **Documents.** The constitution, by-laws and other papers, versioned, uploaded by officials and read by every member
  on the web and in the app. Downloads check membership; the text is read at upload for the AI.
- **Live updates.** Laravel Reverb over WebSockets: private group and user channels, signed per member. The pay
  screen hears when the money arrives, the meeting board and the contributions grid update as officials work, and new
  inbox messages appear at once. Events carry ids and counts only; pages fetch the details
  ([ADR 0013](docs/adr/0013-live-updates-are-signals.md)).
- **Notifications.** Inbox, SMS (Africa's Talking), push (FCM) and email, per kind and in the person's language.
- **Reports.** Trial balance, income statement, balance sheet and the loan portfolio with PAR30, as of any date, with
  CSV downloads, and Excel or PDF made in the background (the official is told when it is ready, and it is deleted
  after a week); an audit log of officials' actions.
- **Overview and approvals.** Officials see cash today (paybill, treasurer and suspense), twelve months of
  contributions by M-Pesa and cash, who is behind, and the loan book with PAR30, as plain SVG charts with the numbers
  in a table. An approvals inbox lists every request waiting for a second official.
- **Imports.** The 2022 Women-group-chama app's members and payments ([ADR 0012](docs/adr/0012-legacy-chama-import.md)),
  and members or past contributions from CSV or Excel: the whole file is checked first, and importing the same file
  twice records nothing twice.
- **AI minutes summary.** Officials can turn a meeting's notes into decisions, action items with owners and dates, and
  the amounts mentioned, in English and Kiswahili, with Claude (Opus 5.5, structured output). It is a suggestion copied
  into the draft for the secretary to edit; every request's tokens are logged against a monthly cap per group, and AI
  is off until a group is switched on. Tests and the demo use a fake driver
  ([ADR 0014](docs/adr/0014-ai-is-a-suggestion-behind-a-driver.md)).
- **Ask the records.** Any member asks a question; Claude answers from the group's documents and the last year's
  minutes, sent as documents with citations on, and the answer shows the passages it quotes. No vector database: every
  record goes, within a budget, with the prefix cached ([ADR 0015](docs/adr/0015-ask-the-records-without-retrieval.md)).
- **Monthly notes.** On the 1st, every member gets a few plain sentences on their month in their language, sent to
  Claude as one Message Batch at half the price and matched back by `custom_id`. The app works out every figure from
  the books and the AI only words them; the figures sit under the note
  ([ADR 0016](docs/adr/0016-monthly-notes-through-message-batches.md)).
- **Queues.** Redis queues worked by Laravel Horizon: payments, notifications, default, imports and AI, with the
  dashboard limited to super-admins with two-factor sign-in.
- **Delivery.** CI on MySQL and PostgreSQL. Production images (php-fpm and nginx, amd64 and arm64) published to GHCR,
  and a tag-triggered deploy with a health check and rollback ([deploy/README.md](deploy/README.md)).

**Tests:** 924 Pest tests at 1.0 (about 19,000 assertions), run on MySQL 8.4 and on PostgreSQL 16 in CI, with
architecture tests for tenancy, alongside PHPStan level 7, Rector, Pint, Oxlint, `tsc` and Vitest.

**Not in 1.0**, parked until a job calls for them ([roadmap](docs/ROADMAP.md)): billing with Cashier, a Filament back
office, the meeting-transcription worker on AWS, the WordPress plugin, hosted monitoring and load tests.

## Run it locally

You need Docker and nothing else. PHP, Composer, Node and the databases run in containers ([Sail](https://laravel.com/docs/sail)).

```bash
git clone https://github.com/brian-chebon/chama-platform-laravel.git
cd chama-platform-laravel
bin/setup
```

Then open http://localhost and sign in as the demo treasurer (`demo.treasurer@example.com`) or a demo member
(`demo.member@example.com`). The password for both is `password`. The API docs are at http://localhost/docs/ and
Mailpit at http://localhost:8025.

`bin/setup` is safe to run again. To start the demo data over, run `./vendor/bin/sail artisan demo:reset`.

## Architecture

```mermaid
flowchart LR
    subgraph clients[Clients]
        web["Web app<br/>Inertia + React"]
        app["Flutter app<br/>(separate repo)"]
    end

    subgraph vm["One VM, Docker Compose"]
        nginx["nginx<br/>(web image)"]
        php["Laravel on php-fpm<br/>(app image)"]
        jobs["Horizon + scheduler<br/>(app image)"]
        reverb["Reverb<br/>WebSockets"]
    end

    mysql[("MySQL 8.4")]
    redis[("Redis")]
    sms["Africa's Talking<br/>SMS"]
    mpesa["M-Pesa Daraja"]
    claude["Claude API"]

    web -- "session" --> nginx
    app -- "REST /api/v1<br/>token, offline sync" --> nginx
    nginx --> php
    php --> mysql
    php --> redis
    jobs --> mysql
    jobs --> redis
    jobs -- "sign-in codes, invites" --> sms
    php -- "STK Push" --> mpesa
    jobs -- "status queries" --> mpesa
    mpesa -- "callbacks" --> nginx
    jobs -- "summaries, answers,<br/>monthly batches" --> claude
    nginx -- "/app/" --> reverb
    web -. "live updates" .-> reverb
    app -. "live updates" .-> reverb
```

Inside the app, the code is split by domain under `app/Domain`: Groups, Identity, Ledger, Contributions, Payments,
Loans, MerryGoRound, Fines, Approvals, Meetings, Documents, Ai, Notifications, Messaging, Realtime, Reports, Imports,
Audit, Statements, Sync, and Shared for the Money type. Every posting goes through `LedgerService::post()`. The
[ADRs](docs/adr/) record the main decisions and why.

## Development

Everything runs through Sail (`./vendor/bin/sail`, or alias it to `sail`):

| What | Command |
|---|---|
| Every check CI runs | `sail composer ci:check` |
| PHP tests (MySQL) | `sail composer test` |
| Browser tests | `sail composer test:browser` |
| Lint and static analysis | `sail composer lint`, `sail composer types`, `sail npm run lint` |
| API docs (commit the result) | `sail composer docs:api` |
| Fresh demo data | `sail artisan demo:reset` |
| README screenshots | see [docs/tools/screenshots.mjs](docs/tools/screenshots.mjs) |

[CONTRIBUTING.md](CONTRIBUTING.md) has the workflow and [docs/SETUP.md](docs/SETUP.md) the tools and accounts.

## Stack

**In use:** Laravel 13 · PHP 8.4 · MySQL 8.4 (CI also runs PostgreSQL) · Redis · Horizon · Reverb (WebSockets) · Sanctum · Fortify (2FA, passkeys) ·
Inertia + React 19 + TypeScript + Tailwind 4 · dompdf · spatie/simple-excel · Scribe · Pest · Larastan · Rector · Pint · Vite+ (Oxlint,
Oxfmt, Vitest) · Playwright · Docker · GitHub Actions

Also: Pennant (AI per group) · the Anthropic PHP SDK (Claude Opus 5.5, Message Batches) · smalot/pdfparser

### Versions at scaffold time (2026-12-01)

Scaffolded with the Laravel installer 5.33 and the official React starter kit (v1.0.1).

| Back end | Version | Front end | Version |
|---|---|---|---|
| Laravel | 13.44.1 | React | 19.3.1 |
| PHP | 8.4 | Inertia (`@inertiajs/react` / `inertia-laravel`) | 3.11.0 / 3.8.0 |
| Fortify | 1.44.0 | TypeScript | 5.9.3 |
| Wayfinder | 0.1.23 | Tailwind CSS | 4.3.5 |
| Pest | 5.3.7 | Vite+ (`vite-plus`) | 1.8.0 |
| Larastan / PHPStan | 3.15.0 / 2.3.7 | laravel-vite-plugin | 3.2.1 |
| Pint | 1.32.3 | Node | 22 LTS |
| Sail | 1.71.0 | | |

## Companion app

[chama-app-flutter](https://github.com/brian-chebon/chama-app-flutter) is the Android, iOS and web app for members and
treasurers, with an offline meeting mode. It uses the API above.

## Docs

- [Specification](docs/SPEC.md) · [Roadmap](docs/ROADMAP.md) · [Setup](docs/SETUP.md)
- [Architecture decisions](docs/adr/) · [Deploying](deploy/README.md) · [Changelog](CHANGELOG.md) · API docs at
  `/docs` when running
- [Contributing](CONTRIBUTING.md) · [Security policy](SECURITY.md)

## Licence

[MIT](LICENSE)
