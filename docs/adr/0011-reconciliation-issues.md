# 0011. Reconciliation raises issues; two officials close them; nothing is settled on a guess

- **Status:** accepted
- **Date:** 2026-12-05

## Context

M-Pesa and the books drift apart in a few known ways (SPEC §10):

- A prompt's callback never arrives, and the five status queries after it (ADR 0008) all say "being processed".
- A status query settles a prompt as paid but reports no receipt and no amount.
- Safaricom reports a different amount from the one asked for.
- Money reaches 2900 (unallocated receipts): a paybill payment nobody could match (ADR 0010), or a prompt paid after
  its member left or its schedule closed.
- Someone posts to 2900 outside an allocation, so the account no longer equals the payments waiting in it.

Officials need to see these in one place, and every one of them is about money, so SPEC §1 asks for two officials.

## Decision

- **A run, nightly at 02:00 EAT and on demand** (`payments:reconcile`, and "Check now" on the page, which queues a job
  that is unique per group). Each run is kept in `reconciliation_runs` with what it did, so the page says when the
  books were last checked.
  1. Prompts still pending 10 minutes after they were sent are asked about again (200 per group per run). Safaricom's
     answer settles them through `SettleStkRequest`, as a callback would. Unreachable is counted, not guessed.
  2. Issues are raised, idempotently, for every case above. Raising also repairs an issue that was missed.
  3. Issues whose cause is gone close themselves: a stuck prompt that a late callback settled, a missing receipt that a
     late callback filled in. Nothing else closes without two officials.
  4. 2900 in the ledger is compared with the unallocated paybill payments plus the prompts paid into 2900. A difference
     opens one `suspense_mismatch` issue; a different difference replaces it, and agreement closes it.
- **Settling as it happens.** `SettleStkRequest` raises `unmatched_prompt` and `amount_mismatch` at once, and a
  callback after a status query fills in the receipt (the money doesn't move again).
- **Closing.** Allocations keep their own approval (ADR 0010), now for either kind of payment held in 2900: both
  models implement `HeldInSuspense`. Everything else goes through a new approval action, `issue_resolution`, whose
  `details` carry the proposed outcome:
  - a stuck prompt was **paid** (receipt and date from the M-Pesa statement; settles it, counting the money) or **not
    paid** (marks it failed);
  - a missing **receipt** is this one;
  - a difference is **acknowledged**, with the maker's reason as the explanation.

  Receipts are ten capitals and digits and must not already be on any prompt or paybill payment, in any group. The
  checker's approval re-checks everything, so if M-Pesa settled the prompt in between, nothing is decided.
- **Who.** Officials only (chairperson, treasurer, secretary), on the web. The app gets the list when it has an
  approvals inbox.

## Consequences

- Nothing about money is settled on a guess or by one person. The cost is a second official for every issue, even
  small ones; groups have three officials, and the issues wait without blocking anything else.
- A loan repayment taken from 2900 (`RecordLoanRepayment` with `fromSuspense`) doesn't mark any payment allocated, so
  it shows as a `suspense_mismatch` until acknowledged. Making loan repayments an allocation target, like
  contributions, would remove that; it is the next step if groups use it.
- Re-queries cost Daraja calls. 200 per group per night is far above what a group sends, and the rest wait for the next
  run.
- A prompt that never reached Safaricom (no CheckoutRequestID) can only be closed as not paid.
