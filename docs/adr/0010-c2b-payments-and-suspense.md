# 0010. Paybill payments find their group by shortcode, and anything unclear waits in 2900

- **Status:** accepted
- **Date:** 2026-12-04

## Context

Members also pay the group's paybill or till directly, without a prompt (Daraja's C2B API). Safaricom posts each
payment to a confirmation URL, and, if the group asks Safaricom to switch it on, to a validation URL first.

- The body names the paybill or till (`BusinessShortCode`) and the account number the payer typed (`BillRefNumber`),
  not a group or a member. A till payment has no account number at all.
- Validation is off by default, and when it is on Safaricom completes the payment anyway if we don't answer within
  about eight seconds. So confirmations can carry any account number, and the money has already moved.
- Daraja refuses callback URLs containing "mpesa", "safaricom", "exe", "cmd", "sql" or "query", in any case. In
  production the URLs are registered once; changing them means deleting them on the Daraja portal first.
- v2 bodies carry a masked phone number (`2547 ***** 126`) and the payer's names.

A group may also have several contribution schedules (savings and welfare, say), and the account number only names
the member.

## Decision

- **Which group.** Each group collects into its own paybill or till, so `mpesa_settings.shortcode` is now unique.
  `C2bGroupLocator` finds the group by shortcode or till number. Like `StkRequestLocator` (ADR 0008), it is a documented
  bypass of the tenant scope that reads only `group_id`; everything after runs inside the group. Outside production,
  a shortcode no group has set up goes to the test group named by `MPESA_C2B_GROUP`, because sandbox groups share the
  platform's test shortcode.
- **Validation** only reads and answers at once. It rejects (C2B00012) only a paybill account number that is no member
  who can pay, so the payer can retype it; a till, an unknown shortcode or anything doubtful is accepted. URLs are
  registered with `ResponseType` Completed, so this platform being down never stops a member paying their group.
- **Confirmation** is stored first and worked by a queued job, as for STK (ADR 0008). The TransID is unique across
  groups, so a repeated confirmation counts once.
- **Matching.** The account number is a member number, read loosely ("7", "0007", "M7"). A payment is the member's
  contribution at once (Dr 1000, Cr the schedule's account) only if the member can contribute and the group has
  exactly one open schedule. Otherwise it is received into 2900 (Dr 1000, Cr 2900) with a reason and a
  reconciliation issue. The platform never guesses which schedule a payment is for.
- **Allocation** uses the two-official approvals table (ADR 0009). The maker's proposal (member and schedule) is
  stored on the approval in a new `details` column, so the checker approves exactly that. Approving records the
  contribution out of suspense (Dr 2900, Cr the schedule's account), dated the day the money arrived, and closes the
  issue, in the same transaction as the decision.
- **Personal data.** Only the masked number and the first name are kept on the receipt, to help officials allocate.
  The full body stays encrypted in the callback inbox and is pruned after 90 days.

## Consequences

- Money that arrives is always in the books the moment it is processed, either as a contribution or in 2900; officials
  never have to type in a paybill payment.
- A group with two schedules sees every paybill payment in 2900 until it is allocated. That is the price of never
  guessing; an account-number format that names the schedule can come later if groups ask for it.
- An allocation approved after a fines run is dated when the money arrived, but the fine already charged stays; officials
  waive it if they agree it was paid on time.
- Loan repayments and fine payments can later be allocation targets too: the same approval, with a different `details`
  shape and a `fromSuspense` posting in their own actions.
