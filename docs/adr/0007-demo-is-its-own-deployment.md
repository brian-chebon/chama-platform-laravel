# 0007. The public demo is its own deployment, rebuilt from scratch every night

- **Status:** accepted
- **Date:** 2026-12-01

## Context

SPEC §25 asks for a public demo:
- fictional groups with two years of history;
- shared demo logins (a treasurer and a member) in a sandbox group;
- a nightly reset at 03:00 EAT, and a banner saying the data is made up.

Anyone can use the shared logins, so the demo's data will be changed by strangers.

Resetting only the demo groups inside a database that also holds real groups would mean deleting tenant rows across
every table, in foreign-key order, including ledger entries that are otherwise immutable. That code would have to grow
with every new table, and one mistake would touch real money records. A public treasurer login on the same deployment
as real groups is also a needless risk.

## Decision

- **Its own deployment.** The demo runs as a separate deployment with `DEMO_MODE=true`. A deployment with real groups
  never sets it.
- **`php artisan demo:reset`** runs `migrate:fresh` and then `DemoSeeder`.
  - It refuses to run unless demo mode is on.
  - In production it also needs `--force`.
  - The scheduler runs it at 03:00 EAT, only in demo mode. `ledger:verify` moved to 03:30 so it never meets a
    half-built database.
- **`DemoSeeder` uses the domain actions:** `CreateGroup`, `CreateSchedule`, `RecordContribution` and
  `VoidContribution`. So the ledger, arrears and statements in the demo are produced by the same code as real ones.
  - It sets the clock to each payment's date while recording it.
  - A fixed random seed makes every reset identical.
- **The two demo logins are locked** by the `ProtectDemoLogins` middleware: no changes to the password, email, 2FA or
  passkeys, no password resets, and no account deletion. That is the "read-only demo users" in the roadmap.
  - Everything else stays open. For example, the demo treasurer can record contributions in the sandbox group until
    the next reset.
- **Everyone in the demo is made up.** Every other person gets a random password nobody knows. Emails are at
  example.com, and nobody has a phone number.

## Consequences

- The reset is simple, and it can't drift from the schema: whatever the migrations create, it rebuilds.
- Anyone who registers on the demo is wiped at the next reset. The banner says so.
- For about a minute each night (the seed takes roughly 45–60 s), pages error while the database rebuilds.
- The seeder must grow with each feature (loans, fines, meetings) so the demo keeps showing them.
- The officials' 2FA rule (SPEC §12) has to exempt the demo treasurer. Otherwise the shared login can't get in,
  because it can't set up 2FA either.
- Revisit if real pilot groups and the demo ever need to share one server. That would need a per-group reset and its
  own ADR.
