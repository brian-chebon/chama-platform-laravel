# 0009. Two-official approvals in one polymorphic table

- **Status:** accepted
- **Date:** 2026-12-03

## Context

SPEC §1 and CLAUDE.md rule 5 say that loans, payouts, fine waivers and the allocation of unmatched receipts need two
different officials: one asks (the maker), another decides (the checker). Fine waivers are the first of these to be
built. The others follow in Phase 2, and each would otherwise grow its own "requested by / approved by" columns and its
own copy of the checks.

## Decision

- One `approvals` table (SPEC §3): the group, an `action` (`fine_waiver` now), a polymorphic `subject`, the maker and
  their reason, the status (`pending`, `approved` or `rejected`), the checker, a decision note and the decision time.
- `App\Domain\Approvals\TwoOfficials` holds the rule once:
  - only active officials can ask or decide;
  - a reason is required;
  - one pending request per subject and action;
  - a request is decided once;
  - the checker is never the maker.
  - `decide()` runs the approved effect (for a waiver, reversing the fine's charge) in the same transaction as the
    decision, so neither is saved without the other.
- The database holds maker ≠ checker as well: a CHECK constraint (`checker_id IS NULL OR checker_id <> maker_id`) on
  MySQL and PostgreSQL.
- Each feature keeps its own actions around it (`RequestFineWaiver`, `DecideFineWaiver`) for the checks that belong to
  the subject, such as "only an outstanding fine can be waived".

## Consequences

- Loans, payouts and allocations add an `ApprovalAction` case and two small actions, not a new approval mechanism.
- The approvals inbox (SPEC §16, Phase 3) is one query over one table.
- A polymorphic subject has no foreign key, so a subject's deletion isn't stopped by the database. Fines, loans and
  receipts are never deleted (the ledger keeps them), so this costs nothing today.
- Rejected requests stay as history; asking again creates a new row.
