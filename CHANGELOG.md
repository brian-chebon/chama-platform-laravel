# Changelog

Notable changes to the platform, newest first. Versions follow [Semantic Versioning](https://semver.org); the format
follows [Keep a Changelog](https://keepachangelog.com).

## [1.0.0] - 2026-12-08

The first release: the whole platform runs locally with one command (`bin/setup`), on four fictional demo groups with
two years of history. There is no hosted demo; the companion app's web demo is linked from the README.

### Groups, members and sign-in

- Single-database multi-tenancy: every record belongs to a group, behind a global scope that fails closed and an
  architecture test.
- Officials invite members by phone; roles live on the membership; officials must use two-factor sign-in on the web.
- The app signs in with a texted code and keeps a 30-day device token; members add and confirm their own email.
- Join links open the Android app (App Links); a browser gets a page that names no group or person.
- Closing an account anonymises the member and keeps the group's books whole.

### Money

- A double-entry ledger in integer cents: postings are never edited, only reversed, and `ledger:verify` checks every
  group nightly.
- Contribution schedules, periods and arrears; member statements as JSON and PDF, in English or Kiswahili.
- M-Pesa Express (STK Push) for contributions, fines and loan repayments, with an `Idempotency-Key` so a retry never
  rings the phone twice; paybill and till payments (C2B), with unclear money held in a suspense account until two
  officials allocate it.
- Nightly and on-demand reconciliation of M-Pesa against the books, raising six kinds of issue for two officials.
- Fines by rule, by hand and when a meeting closes; part payments; waivers that need two officials.
- Loans: products, eligibility with guarantors, two-official approval, flat and reducing schedules checked against
  shared test vectors, repayments, penalties, and default and write-off with the guarantors paying first.
- Merry-go-round cycles, swaps and two-official payouts.

### Meetings, documents and AI

- Meetings: attendance (offline from the app too), absence and late fines, minutes from draft to published, and a live
  board on the day.
- Group documents, versioned, with their text read at upload.
- Claude (Opus 5.5) behind one driver interface with a fake for tests and the demo: a summary of a meeting's notes as
  structured output, "Ask the records" answered with citations and no vector database, and a monthly note per member
  through Message Batches. Every request's tokens are logged against a monthly cap per group.

### Web app, reports and imports

- Inertia, React and TypeScript, in English and Kiswahili: group home, members, a members × periods contributions grid,
  an Overview page (cash today, twelve months of contributions, arrears, the loan book with PAR30) and an approvals
  inbox.
- Trial balance, income statement, balance sheet and loan portfolio as of any date, with CSV downloads and queued Excel
  and PDF exports.
- Members and past contributions imported from CSV or Excel, all or nothing, and the 2022 Women-group-chama app's data.

### API, live updates and notifications

- REST API v1 for the app: RFC 9457 errors, cursor pagination, rate limits, and offline sync (push with idempotency
  keys, pull with a cursor and tombstones). Scribe docs and the OpenAPI file are committed and checked in CI.
- Live updates over Laravel Reverb on private group and user channels.
- Notifications by inbox, SMS (Africa's Talking), push (FCM HTTP v1) and email, chosen per kind, in the person's
  language.

### Security and delivery

- Security headers and a nonce-based CSP, an audit log of officials' actions, devices and a data download, and signing
  out other browsers.
- Redis queues worked by Horizon.
- Production images (php-fpm and nginx, amd64 and arm64) on GHCR, and a tag-triggered deploy with a health check and
  rollback.
- CI on every push: Pint, PHPStan level 7, Rector, Oxlint, Oxfmt, `tsc`, Vitest, and Pest on MySQL 8.4 and PostgreSQL 16.

[1.0.0]: https://github.com/brian-chebon/chama-platform-laravel/releases/tag/v1.0.0
