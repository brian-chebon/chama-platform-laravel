# Architecture decision records

One file per significant decision, numbered in order: `0001-record-architecture-decisions.md`, `0002-...`.

Each record is short:

- **Status:** proposed, accepted, or superseded by NNNN.
- **Context:** the problem and the forces at play.
- **Decision:** what we chose.
- **Consequences:** what gets easier, what gets harder, and what we'd revisit and when.

## Index

| ADR | Decision | Status |
|---|---|---|
| [0001](0001-record-architecture-decisions.md) | Record architecture decisions | accepted |
| [0002](0002-single-database-tenancy.md) | Single-database tenancy with a group scope that fails closed | accepted |
| [0003](0003-money-as-integer-cents.md) | Money as integer cents | accepted |
| [0004](0004-double-entry-ledger-cash-basis.md) | Double-entry ledger, with interest recognised on a cash basis | accepted |
| [0005](0005-vite-plus-front-end-toolchain.md) | Front-end checks with Vite+ instead of ESLint and Prettier | accepted |
| [0006](0006-roles-as-a-membership-column.md) | Roles as a column on memberships, not spatie/laravel-permission | accepted |
| [0007](0007-demo-is-its-own-deployment.md) | The public demo is its own deployment, rebuilt from scratch every night | accepted |
| [0008](0008-mpesa-callbacks-find-their-group.md) | M-Pesa callbacks are stored first and find their group afterwards | accepted |
| [0009](0009-two-official-approvals.md) | Two-official approvals in one polymorphic table | accepted |
| [0010](0010-c2b-payments-and-suspense.md) | Paybill payments find their group by shortcode, and anything unclear waits in 2900 | accepted |
| [0011](0011-reconciliation-issues.md) | Reconciliation raises issues; two officials close them; nothing is settled on a guess | accepted |
| [0012](0012-legacy-chama-import.md) | Importing the 2022 chama app: members and opening savings only | accepted |
| [0013](0013-live-updates-are-signals.md) | Live updates are signals: ids and counts on the wire, details from the API | accepted |
| [0014](0014-ai-is-a-suggestion-behind-a-driver.md) | AI is a suggestion behind a driver: one interface, a fake by default, every token logged | accepted |
| [0015](0015-ask-the-records-without-retrieval.md) | Ask the records sends every record, with citations, and adds retrieval only when they stop fitting | accepted |
| [0016](0016-monthly-notes-through-message-batches.md) | Monthly notes go through the Message Batches API, written from figures the app works out | accepted |
