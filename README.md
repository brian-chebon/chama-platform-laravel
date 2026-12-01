# Chama Platform

[![CI](https://github.com/brian-chebon/chama-platform-laravel/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/brian-chebon/chama-platform-laravel/actions/workflows/ci.yml)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

A multi-tenant platform for chamas (savings groups), welfare groups and small SACCOs in Kenya. It covers contributions,
fines, loans and merry-go-round payouts, all recorded on a double-entry ledger, with M-Pesa collection and automatic
reconciliation.

> **Status: in development.** Nothing below is finished until it's ticked in [docs/ROADMAP.md](docs/ROADMAP.md). The
> live demo link and screenshots will appear here when Phase 1 ships.

## What it will do

- **Groups and roles.** Each group is a separate tenant, with roles for members, treasurer, secretary and chairperson.
  Loans and payouts need two officials to approve them.
- **Ledger.** Contributions, fines, loans (flat or reducing-balance) and merry-go-round payouts are posted to an
  immutable double-entry ledger. Statements and reports are derived from it.
- **M-Pesa.** STK Push and paybill (C2B) collection, with duplicate-safe callbacks and nightly reconciliation.
- **Live updates.** Payments and meetings update in real time over WebSockets. Reminders go out by SMS and push
  notification, in English and Kiswahili.
- **API.** A REST API (OpenAPI documented) with offline-sync endpoints for the Flutter app.
- **AI.** Members can ask questions about their group's constitution and minutes and get answers with citations.
  Meeting voice notes are transcribed and summarised.
- **WordPress plugin.** For SACCO websites: a loan calculator and a membership application form.

## Stack

Laravel · PHP 8.4 · MySQL (CI also runs on PostgreSQL) · Redis · Laravel Horizon, Reverb, Sanctum, Pennant, Cashier ·
Inertia + React + TypeScript + Tailwind · Filament · Pest · Larastan · Rector · Vitest · Docker · GitHub Actions · AWS
(Lambda, SQS, S3, SES) · Terraform · Python (transcription worker) · Sentry · OpenTelemetry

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

`chama-app-flutter` is the Android, iOS and web app for members and treasurers, with an offline meeting mode. The link
will be added when that repo is public.

## Docs

- [Specification](docs/SPEC.md)
- [Roadmap](docs/ROADMAP.md)
- [Setup](docs/SETUP.md)
- [Architecture decisions](docs/adr/)
- [Deploying](deploy/README.md)
- [Contributing](CONTRIBUTING.md) · [Security policy](SECURITY.md)

## Licence

[MIT](LICENSE)
