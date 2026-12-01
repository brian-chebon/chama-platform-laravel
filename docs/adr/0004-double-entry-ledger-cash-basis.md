# 0004. Double-entry ledger, with interest recognised on a cash basis

- **Status:** accepted
- **Date:** 2026-12-01

## Context

Groups need statements they can trust, and officials need to fix mistakes without erasing history. A table of
"payments" with editable amounts can't show who changed what, and it can't prove the books add up. Chamas also need an
answer to "has interest been earned when it falls due, or when it's paid?"

## Decision

**Double-entry.** Every financial event is one journal entry with two or more lines, and the entry's debits equal its
credits (SPEC §4 has the chart of accounts and the posting table).

- `LedgerService::post()` is the only way to write to the ledger. It checks the shape (two or more lines, one side per
  line, balanced), that the accounts and members belong to the current group, and that member sub-ledger accounts name
  a member.
- It writes the entry, its lines and the `balances` projection in **one database transaction**, holding a lock on the
  group row so postings in one group are serialised.
- **Immutable:** entries and lines are never updated or deleted. A mistake is corrected with `reverse()`, a mirror-image
  entry linked by `reversal_of_id` (an entry can be reversed once), followed by a correct new entry.
- **Idempotent:** an entry can carry an idempotency key, unique per group (for example `mpesa:{receipt}`). Posting the
  same key with the same lines again returns the original entry, so retried jobs and duplicate callbacks don't
  double-post. The same key with different lines is rejected.
- The database backs the rules it can: amounts are `bigint` cents, and a `CHECK` constraint makes each line exactly one
  positive side.
- `balances` is a projection that can always be rebuilt from the lines. `php artisan ledger:verify` reports unbalanced
  entries, a non-zero trial balance and projection drift, and `--repair` rebuilds the projection.
- AI never writes to the ledger (CLAUDE.md rule 7).

**Cash basis for interest.** Interest income (4000) is recognised when a repayment is received. Loan disbursement debits
Loans receivable (1100) with the principal only, and the interest still owed is read from the loan's installment
schedule, not from the ledger.

## Consequences

- The trial balance is zero by construction, and tests check that over generated postings.
- History is never lost; corrections are visible in statements as reversals.
- Cash basis matches how chamas think ("we earned what came in"). It needs no month-end accrual job, and a member's
  statement only shows money that actually moved.
- The income statement shows interest received, not interest earned. Arrears and PAR30 come from the schedules.
- Revisit if a SACCO needs accrual accounting (for example for SASRA or IFRS 9 reporting). That would add an accrual job
  and an interest receivable account, in a new ADR.
