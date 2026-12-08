# Roadmap

Work top to bottom. Each phase ends with a deployed, working state and green CI. Tick tasks as they're merged.
Section references (§) point to `docs/SPEC.md`.

> **Scope for v1.0 (decided 2026-12-08).** This is a portfolio project, so v1.0 is the platform as it runs locally with
> one command (`bin/setup`) on the fictional demo data, with green CI and published images. Items still unticked below
> are **parked**: each is built only if a job being applied for asks for it. Hosting (and with it the live demo, the
> ZAP scan and S3) waits for a reason to pay for a server. `CHANGELOG.md` lists what 1.0 does; a `v*` tag makes the
> GitHub release from it (`.github/workflows/release.yml`).

## Phase 0: setup (before feature code)

- [ ] Tools installed and verified (`docs/SETUP.md` §1).
  - 2026-12-01: PHP 8.4 (php.new), Composer, Docker, Node 22 and Git signing are done. Terraform, the AWS CLI,
    cloudflared, the Stripe CLI, k6 and uv are installed when their phase starts.
- [x] Open decisions confirmed with Brian: product name, hosting, licence. See the private brief.
  - 2026-12-01: licence MIT. Product name and hosting deferred to Phase 1 (the name stays "Chama Platform").
- [x] Scaffold Laravel with the official **React starter kit**.
  - The folder isn't empty, so scaffold in a temp dir and move the files in.
  - Do not overwrite `CLAUDE.md`, `README.md`, `.gitignore` or `docs/`. The `.gitignore` here already has Laravel's
    entries.
- [x] Sail with mysql, pgsql, redis and mailpit. The app boots and `/up` returns 200.
- [x] Tooling:
  - Pest (with the arch and browser plugins), Larastan (start at level 6 and raise it as code lands), Pint and Rector.
  - 2026-12-01: Larastan starts at level 7, the kit's setting, which already passes.
  - Front end: the kit's Vite+ toolchain, Oxlint, Oxfmt, `tsc` and Vitest, instead of ESLint and Prettier (ADR 0005).
  - composer/npm scripts named `lint`, `types` and `test`.
- [x] `.github/workflows/ci.yml`:
  - Lint and static analysis.
  - Pest on a **MySQL 8.4 + PostgreSQL 16** matrix, with a Redis service.
  - Vitest, and an asset build.
  - CI badges in the README.
  - 2026-12-01: in place, with Rector, Vitest and the browser smoke tests added by the Tooling task. The starter kit's
    `tests.yml` is gone.
- [x] Repo files:
  - LICENSE (MIT unless Brian says otherwise), a short `CONTRIBUTING.md`, and a PR template.
  - Dependabot for composer, npm and actions, plus `SECURITY.md`.
- [x] ADRs:
  - 0001: record decisions.
  - 0002: single-database tenancy.
  - 0003: money as integer cents.
  - 0004: double-entry ledger with cash-basis interest.
  - 2026-12-01: also 0005, front-end checks with Vite+ instead of ESLint and Prettier.

## Phase 1: foundations

**Done when:** the deployed demo has login, groups, members, cash contributions and a statement, and CI is green.

- [x] Domain folders `app/Domain/*`. Groups table, `BelongsToGroup` trait, `CurrentGroup` resolver, and an arch test
  plus cross-tenant feature tests (§3, CLAUDE.md rule 1).
- [x] Users, memberships and invites (SMS/email link). Roles as a membership column (ADR 0006). Policies (§1, §12).
  - [x] Invite by phone over the API with an SMS, accept/decline, re-invite after exit, phone-only users.
  - [x] 2026-12-05: join links for the app (app SPEC §3.11): the invite text links to `/join/{invite}`, which the
    Android app opens through App Links (`/.well-known/assetlinks.json` from `ANDROID_APP_PACKAGES` and
    `ANDROID_APP_SHA256`); in a browser the page says to get the app, names no group or person, and uses the
    invitee's language.
  - [x] Web screens for inviting, and a way for members to add and verify their own email.
  - 2026-12-03: `PUT me/email` keeps the address in `pending_email` and mails a signed link. The page behind it
    confirms with a button (mail scanners only open links), then sends a phone-only member on to choose a web
    password. The web profile page uses the same flow. 5 requests an hour per person, shared by app and web.
- [x] Web auth from the starter kit, with 2FA enforced for officials. API OTP login (fake SMS driver), Sanctum device
  tokens with abilities, and device management (§12).
  - [x] API OTP login with `log`/`array`/Africa's Talking drivers, 30-day device tokens with role abilities, logout,
    and `GET/POST/DELETE devices`.
  - [x] 2FA enforced for officials on the web (`officials.2fa`), with the demo logins exempt.
- [x] Money value object. Ledger:
  - accounts (default chart created with each group), journal entries/lines and `LedgerService::post()`;
  - the balances projection and `ledger:verify`;
  - invariant tests over generated postings (§4, §5).
- [x] Contribution schedules and periods. Cash contributions (web + API). Arrears. Member statement as JSON and PDF (§6).
  - 2026-12-01: domain layer done (schedules, overrides, periods, record/void, arrears, JSON statement). Web, API
    and PDF still to do.
  - 2026-12-01: the statement as a PDF (dompdf, in the reader's language), from the API with `format=pdf` and from
    the web at `groups/{group}/members/{member}/statement.pdf`. Recording contributions on the web is still to do.
  - 2026-12-03: done. The web records cash (2026-12-02); the app records it offline through sync push
    (`contribution.cash_recorded`, §14), which is the API's write path for cash in §13, so there is no separate
    `POST contributions`.
- [x] API v1 skeleton (§13):
  - 2026-12-01: nested routes, problem+json, cursor pagination, the 60/min limit, and me, groups, members, statements
    and contributions.
  - 2026-12-01: Scribe writes static docs to `public/docs`, served at `/docs`, with `openapi.yaml` and the Postman
    collection committed. CI regenerates them and fails if the committed copy is stale. Example responses are
    captured from real responses by `ApiExamplesTest`.
  - versioning, resources, problem+json errors, cursor pagination and rate limits;
  - Scribe docs generated in CI, with the OpenAPI file committed.
- [x] Sync push/pull with the idempotency log and tombstones (§14), which the app's offline mode needs.
  - 2026-12-02: push applies `contribution.cash_recorded` (attendance and minutes drafts answer `unsupported_type`
    until meetings exist). Pull reads a per-group change log of members, schedules and contributions; `sync:prune`
    compacts it nightly and keeps tombstones 90 days.
- [x] Inertia React (§16):
  - app layout, dashboard v1, members and the contributions grid;
  - the EN/SW switch.
  - [x] 2026-12-02: group switcher and group pages (home, members with invite, contributions with "record cash"),
    starting a group, and setting up contribution schedules (chairperson or treasurer). The members page pages by 50
    with Previous/Next links; the contributions grid lists every member on one page.
  - [x] 2026-12-03: the contributions grid is members × periods (the latest 12), with payments covering the oldest
    period first so each row adds up to the member's arrears.
  - [x] EN/SW switch for the app's own pages, the sidebar and server messages (`lang/sw.json`). The kit's sign-in and
    settings pages, and domain error messages, are still English only.
- [x] `DemoSeeder` and `demo:reset`, with read-only demo users (§25).
  - 2026-12-01: ADR 0007. The demo is its own deployment (`DEMO_MODE=true`). `demo:reset` runs `migrate:fresh` and
    seeds four groups with 24 months of contributions through the domain actions, nightly at 03:00 EAT. The two demo
    logins are locked against account changes. There's a banner on every page and the logins are on the login page.
- [ ] Production image (multi-arch) and `deploy/docker-compose.prod.yml`. VM provisioned per §23: TLS, UFW, swap,
  unattended upgrades.
  - 2026-12-01: the `app` (php-fpm) and `web` (nginx) images, the compose file and `deploy/scripts/deploy.sh` are
    done (`deploy/README.md`). Provisioning the VM waits for the hosting choice.
- [ ] `.github/workflows/deploy.yml`:
  - a tag builds and pushes the image to GHCR;
  - then SSH deploy, `migrate`, a health check, and rollback if it fails.
  - 2026-12-01: written. `main` publishes `edge` images; the deploy job is skipped until the `DEPLOY_HOST` variable
    is set, so it is untested against a real server.
- [ ] README v1:
  - what it is, live demo + demo login, screenshots;
  - a Mermaid architecture diagram;
  - one-command local setup, and badges.
  - 2026-12-01: done except the live demo link, which waits for hosting. Screenshots come from the demo data via
    `docs/tools/screenshots.mjs`, and `bin/setup` is the one-command, Docker-only setup.

## Phase 2: money

- [x] Redis + Horizon, with queues `default`, `payments`, `notifications`, `imports` and `ai`. The dashboard is gated to
  super-admins.
  - 2026-12-03: three supervisors (`payments`, `general`, `long`); jobs name their queue with `#[Queue]`. The
    super-admin flag is set by `users:super-admin`, and `/horizon` needs it plus 2FA in every environment. Horizon
    replaces the queue worker in the production compose file. Cache, sessions and queues use Redis.
- [x] `PaymentGateway` interface and `FakeGateway`. Daraja driver (§10):
  - OAuth cache, STK Push, and the callback route (secret path, idempotent, queued);
  - STK query on timeout.
  - 2026-12-03: API `POST payments/stk` and `GET payments/{p}`. Callbacks are stored encrypted, then settled by a
    `payments` job (ADR 0008). A paid prompt becomes an M-Pesa contribution, or goes to 2900 if the member has left.
  - The query retries five times and then leaves the request pending for reconciliation. The demo's fake gateway pays
    every prompt after 5 s.
  - Still to do: a settings page for a group's own paybill, a "Pay by M-Pesa" button on the web, and a first run
    against the real sandbox to confirm the response shapes (SPEC §10, "What is verified").
  - 2026-12-05: `POST payments/stk` takes an `Idempotency-Key` (SPEC §13), so the app's retry after a dropped
    connection gets the first payment back instead of a second prompt.
  - 2026-12-07: the same prompt pays a member's own fine (`fine_id`) or a repayment on their own loan (`loan_id`), up
    to what is owed on it; exactly one of `schedule_id`, `fine_id` and `loan_id` (a database CHECK holds that too).
    A paid prompt is a fine payment (Dr 1000, Cr 1200) or a loan repayment (penalty, interest, then principal) with
    no official named, since Safaricom vouches for it; if the fine or loan was settled another way while the prompt
    was open, the money goes to 2900 for two officials, as with contributions. Payments now say what they pay in
    `for` (`type`, `id`, `name`); `schedule` is null for fines and loans.
- [x] C2B (§10, §4):
  - register URLs, validation and confirmation;
  - the 2900 suspense account, and allocation with two approvals.
  - 2026-12-04: ADR 0010. `mpesa:register-c2b` registers v2 URLs under `/api/webhooks/c2b/` (Daraja refuses "mpesa"
    in a URL). Payments find their group by shortcode or till number. A member number with one open schedule is a
    contribution at once; anything else waits in 2900 with a reconciliation issue until two officials allocate it.
    The allocation screen comes with the reconciliation-issues screen below, and a first sandbox run must confirm the
    body shapes.
- [x] Nightly reconciliation job and a reconciliation-issues screen (§10).
  - 2026-12-05: ADR 0011. `payments:reconcile` at 02:00 EAT and "Check now" (a queued job, unique per group) re-query
    pending prompts, raise six kinds of issue, close those M-Pesa settled itself, and compare 2900 with the payments
    waiting there. The officials' page `groups/reconciliation` allocates money in 2900 (paybill payments and prompts
    paid into 2900) and closes the rest with two officials. A late callback now fills in the receipt a status query
    couldn't give. The demo's Sandbox Chama has two paybill payments waiting. The Kiswahili strings need Brian's
    review.
- [x] Fines: rules, a daily scheduler, and waivers with two approvals (§6).
  - 2026-12-03: domain layer done: fine rules, fines charged by hand or by `fines:apply` (06:00 EAT, late
    contributions), and waivers through the new two-official `approvals` table (ADR 0009). Paying a fine, absence and
    late-arrival fines (with meetings), and the web and API screens are still to do.
  - 2026-12-05: meetings charge absence and late-arrival fines when closed. Fines are paid to the treasurer in parts
    (`PayFine`; a partly paid fine can't be waived), and the API (`fines`, `fine-rules`) and the web page
    `groups/fines` cover charging, paying, waiving by two officials and the rules. The demo's older meeting fines are
    paid.
- [ ] Loans (§7):
  - products, eligibility, application, guarantors, two-official approval and disbursement;
  - flat and reducing schedules, repayment allocation and the penalty job;
  - **`docs/loan-test-vectors.json`**, with tests that read it.
  - 2026-12-01: the schedule calculator and the vectors are done: 13 cases generated by an independent exact-fraction
    script (`docs/tools/generate_loan_vectors.py`). Products, lifecycle, approvals and repayments are still to do.
  - 2026-12-04: the domain is done (`app/Domain/Loans`): products, the eligibility rules with guarantor locks and a
    quote, application and guarantor answers, submission, two-official approval (`loan_approval`), cancelling,
    disbursement with the fee, repayment allocation (also from unallocated receipts) and `loans:penalties`. 61 tests,
    the shared vectors included on disbursed loans. The API and web screens are next; defaulting and write-off later.
  - 2026-12-04: API v1 for the app: products, quote, apply, guarantee, submit, cancel, recommend and decide.
  - 2026-12-04: web pages (`groups/loans`, `groups/loan`): products for the chair and treasurer, applying with
    guarantors, each next step by role, the schedule and repayments; the demo seeds a loan in each state. The Kiswahili
    strings for the loan pages need Brian's review.
  - 2026-12-07: defaulting and write-off. An official other than the borrower marks an active loan defaulted at 90
    days late (nothing posted; the borrower can still pay). Two officials write it off (`loan_write_off`): when asked,
    the guarantors' pledges come out of their savings first (Dr 2000, Cr 1100), and the rest goes to the new expense
    account 5200 Loan losses (a migration adds it to every group). The loan page has the steps, days late and how a
    written-off loan was closed; the approvals inbox lists the request. Still to do: repaying a written-off loan
    (recovery income).
  - 2026-12-07: guarantors are told (`guarantee_called`, push and SMS by default): when an official asks to write off
    with the guarantors paying, each one who accepted hears the most that could be taken; when it is approved, how
    much was taken.
- [ ] Merry-go-round cycles and slots (§8).
  - 2026-12-04: cycles on a pot schedule (random draw or fixed order), slots with payout dates, swaps (both members
    + an official), two-official payouts from each recipient's 2100 line, skips, `GET groups/{g}/merry-go-round` and
    the web page. Reminders before a round and the meeting board come with notifications and meetings.
- [x] Notifications (§11):
  - Africa's Talking SMS (sandbox), FCM (HTTP v1), and mail via Mailpit locally / SES in production;
  - user preferences, and EN/SW templates.
  - 2026-12-05: five kinds of message (payment confirmed, contribution due in two days, approval needed, fine
    charged, meeting scheduled) through the inbox, SMS (the existing SmsSender), FCM HTTP v1 push and mail, with
    per-kind choices, in the person's language; `notifications:reminders` at 08:00 EAT; the inbox and choices in API
    v1 and on the web. Push needs a Firebase project and its service account key (Brian's), and the Kiswahili
    strings need Brian's review.
- [x] Reverb: private channels and events (§15). Echo in React. Live meeting mode (§9).
  - 2026-12-06: Reverb with private `group.{id}` (active members) and `user.{id}` channels; `PaymentConfirmed`,
    `PaymentFailed`, `MeetingUpdated`, `ContributionRecorded` and live inbox messages, as signals with ids and counts
    (ADR 0013), sent after commit and muted while seeding. Echo is configured at run time from the page's `realtime`
    prop; the meeting page has a live board on the day (marked, not yet marked, money counted today), and the grid,
    group home and inbox count update live. API: `GET realtime`, `POST broadcasting/auth`. Sail runs a `reverb`
    service; production runs one behind nginx's `/app/`.
  - 2026-12-07: the live board is part of the meeting itself (`live` on `GET meetings/{id}` and the lists), built by
    `LiveBoard` for the web page and the app alike, so the phone can show the same board.
- [x] Meetings and attendance (absence fines included). Text minutes (§9).
  - 2026-12-05: `app/Domain/Meetings`: scheduling, attendance (last mark wins), closing (unmarked members become
    absent; absence and late-arrival rules charge fines per rule, member and meeting; apologies never), cancelling,
    and minutes with resolutions (draft → reviewed → published by the secretary or chair). API v1 `meetings`, the
    sync types `attendance.marked` and `minutes.draft_saved`, `meeting` in sync pull, and web pages
    (`groups/meetings`, `groups/meeting`). The demo has three held meetings and next month's in every group. The live
    meeting board waits for Reverb; the Kiswahili strings need Brian's review.
- [ ] k6 load test #1: record the baseline in `docs/perf.md` (§24).

## Phase 3: web, admin, billing

- [x] Dashboard v2 (charts, PAR30, arrears, cash position), loan book and approvals inbox.
  - 2026-12-05: the group home (web and `GET groups/{g}`) shows each contribution's next due date and the member's
    amount, and officials see the requests waiting for them as second official, by kind, linked to where each is
    decided. The app's home uses both.
  - 2026-12-07: the officials' Overview page (`groups/overview`, `GroupDashboard`): cash today (paybill, treasurer,
    and what waits in 2900), twelve months of contributions by M-Pesa and cash, month-end cash from the journal,
    members behind on any schedule (most behind first), and the loan book with PAR30, principal by days late (not
    late, 1-30, 31-60, 61-90, over 90) and loans by status. The charts are plain SVG bars with the same numbers in a
    table under "Show the numbers" (no chart library, nothing for the CSP to refuse). The Approvals page
    (`groups/approvals`) lists every request waiting for a second official, split into "yours to decide" and "you
    asked", with whom and how much each is about and a link to where it is decided; fine waivers now link to Fines.
- [x] Reports: trial balance, income statement, balance sheet. Queued Excel/PDF exports (§19).
  - 2026-12-05: the statements and the loan portfolio with PAR30, read from the journal for any date or period (so
    reversals net out), for officials: API v1 `reports/*`, the Reports page, and CSV downloads a spreadsheet can add
    up. Tests check that the trial balance and the balance sheet balance.
  - 2026-12-06: Excel (spatie/simple-excel, amounts as numbers) and PDF (dompdf) exports, queued from the Reports page
    or `POST reports/exports`, in the requester's language, from the same rows as the CSV. The requester is told in
    their inbox, sees and downloads only their own, and exports are deleted with their files after 7 days.
- [ ] Imports from Excel/CSV, plus the legacy importer with `--dry-run` (§19).
  - 2026-12-05: `import:legacy-chama {connection} {group} --as-of= --dry-run` brings the 2022 app's members and
    payments in as members `L-<number>` with opening savings, idempotent and checked for balance; loan types and
    mentors are reported, not imported, and plain-text logins are never read (ADR 0012). Still to do: the Excel/CSV
    templates.
  - 2026-12-05: Members → "Import many from a spreadsheet" (officials): a CSV with `name`, `phone` and optional
    `opening_savings`, up to 200 rows, from a downloadable template. The whole file is checked first (names, Kenyan
    numbers in any form, repeats, people already in the group, amounts as written: "1,500", "KES 2000.50"); one bad
    line and nothing is imported, with every problem listed by line. Then everyone is invited in one transaction
    (texts go after the commit) and the treasurer, only, brings in opening savings on a chosen day. Still to do:
    contributions history.
  - 2026-12-06: the same import takes an Excel workbook (.xlsx, first sheet) as well as CSV: phones Excel kept as
    numbers (712345678) and numeric amounts read as written, and a file that isn't a workbook is refused whole.
  - 2026-12-07: Contributions → "Import past contributions" (treasurer): `member_no` or `phone`, `schedule`, `amount`,
    `received_on`, optional `method`, up to 2,000 rows from CSV or Excel, from a template. All or nothing with every
    problem by line, each row booked on its own date with no texts, and the same file never recorded twice. The
    spreadsheet reading both imports share moved to `SpreadsheetRows`. Still to do: the chunked, queued import with a
    downloadable error report.
- [ ] Filament super-admin (§17).
- [ ] Pennant flags per group. Cashier (Stripe test mode): plans, Checkout, Customer Portal, webhooks → entitlements
  (§18).
- [ ] Security pass (§24):
  - CSP and headers, the audit log, session/device management;
  - data export and anonymisation;
  - OWASP ZAP baseline scan of staging in CI.
  - 2026-12-05: security headers on every response and a nonce-based CSP on pages (Horizon exempt: it needs
    `unsafe-eval`); the audit log of officials' changes on the web and over the API (who, which record, outcome; never
    the form) with a page for officials; Settings → Devices and data, to sign out a phone and download a JSON copy of
    everything held about the person; `SECURITY.md` says what the platform does. Still to do: anonymisation on exit,
    browser-session management, and the ZAP scan (needs staging).
  - 2026-12-05: closing an account anonymises a member (name "Former member"; contact details, secrets, passkeys,
    sign-ins and messages removed; memberships exited, numbers kept) and deletes someone in no group; refused while
    the person owes on a loan or holds an office. Replaces the old "can't be deleted yet" guard. Still to do:
    browser-session management and the ZAP scan.
  - 2026-12-05: Settings → Devices and data → "Sign out other browsers" (password confirmed; locked for the shared
    demo logins), with `AuthenticateSession` on the web, so a new password also ends other browsers' sessions. Sessions
    live in Redis, so they are not listed one by one. `DELETE me` closes the account from the app with a texted code.
    Still to do: the ZAP scan (needs staging).
- [ ] Accessibility pass with axe in browser tests (WCAG 2.2 AA on core pages).
- [ ] Browser tests for login + 2FA, recording a contribution, approving a loan, and the STK flow with the fake gateway.

## Phase 4: AI, integrations, operations

- [x] Documents module, with text extraction at upload (§9).
  - 2026-12-06: versioned uploads by officials (PDF, text, Markdown), a Documents page for every member with older
    versions, private downloads, `GET documents` and downloads in the API, text read on the `imports` queue
    (smalot/pdfparser), scanned PDFs marked unreadable, audit lines, and the demo sandbox's fictional constitution.
  - [ ] Files to S3 in production: add `league/flysystem-aws-s3-v3` and set `DOCUMENTS_DISK=s3` once the host has a
    bucket. Until then they live on the shared `storage` volume.
- [x] AI (§20): all three features, behind one driver interface with a fake (ADRs 0014-0016).
  - [x] "Ask the records" with citations;
    - 2026-12-06: every current readable document and the last year's published minutes as cited plain-text documents
      (no retrieval, a 400,000-character budget, oldest minutes left out first; ADR 0015), `AnswerQuestion` on the `ai`
      queue, quotes kept with their record, `AiAnswerReady` to the asker only, the Ask page, `POST ask` and
      `GET ai-requests[/{id}]`, `resources/prompts/ask-records.md` v1. The demo sandbox answers from its constitution.
  - [x] the minutes summary with a review step;
    - 2026-12-06: `AiModel` interface with the Anthropic SDK driver (Opus 5.5, adaptive thinking, effort `medium`,
      JSON-schema output, cached prompt, server-side fallbacks, streamed) and a fake driver for tests and the demo;
      `resources/prompts/minutes-summary.md` v1; `ai_usage` per request and a monthly cap per group; Pennant flag `ai`
      per group with `ai:switch`; `SummariseMinutes` on the `ai` queue, idempotent on the notes; the meeting page's
      panel with "Use in the minutes"; API `GET|POST meetings/{id}/minutes/summary`; ADR 0014. The demo sandbox has
      AI on and last month's minutes in draft.
  - [x] monthly summaries via Message Batches;
    - 2026-12-06: `ai:monthly-notes` on the 1st (figures worked out from the books, one request per member, batches of
      up to 1,000, `custom_id` = note id) and `ai:collect-batches` every ten minutes; `monthly_note` notification; the
      note and its figures on the group home page; `GET monthly-notes`; `resources/prompts/monthly-note.md` v1;
      ADR 0016. The demo sandbox gets last month's notes from the fake driver.
  - [x] usage log and caps, and refusal handling (built with the minutes summary).
- [ ] Transcriber (§21):
  - Terraform: S3 → SQS + DLQ → Lambda, IAM, CloudWatch and a budget alarm;
  - the Python handler and tests;
  - the signed webhook in Laravel.
- [ ] WordPress plugin (§22):
  - loan calculator block (shared vectors), membership form and settings;
  - WPCS, PHPUnit on wp-env, and a CI job.
- [ ] Observability: Sentry, OpenTelemetry to Grafana Cloud, Pulse, and an uptime check (§23).
- [ ] k6 load test #2 after caching and queues; results in `docs/perf.md`.
- [ ] Terraform `fmt`/`validate`/`tflint` in CI. GitHub OIDC to AWS (no stored keys).
- [ ] Final README: feature tour GIF, architecture, links to the ADRs, performance numbers, security notes.
- [ ] Tag `v1.0.0` and write the CHANGELOG.
  - 2026-12-08: `CHANGELOG.md` is written, and `release.yml` makes the GitHub release from it when the tag is pushed.

## Later (only if a target job asks)

- Kubernetes/Helm chart.
- GraphQL.
- RabbitMQ events.
- KRA eTIMS.
- USSD balance check (Africa's Talking).
- Paystack driver.
