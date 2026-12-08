# Chama Platform: product and technical specification

Section numbers are referenced from `CLAUDE.md` and `ROADMAP.md`. When the code and this file disagree, raise it; don't
silently pick one. External API details (Daraja, Africa's Talking, Stripe, Claude) must be checked against the official
docs at build time.

## 1. Product and users

**Groups served:**
- Chamas: rotating savings, plus investment groups.
- Welfare groups.
- Small SACCOs.

Each group is a tenant. A person can belong to several groups.

| Role | Can do |
|---|---|
| Member | See own balances/statement and group summary, pay by M-Pesa, apply for a loan, read minutes and documents, ask the AI |
| Treasurer | Record cash contributions, allocate unmatched receipts (maker), disburse loans/payouts (maker), reconciliation |
| Secretary | Meetings, attendance, minutes, voice notes, documents |
| Chairperson | Approve (checker) loans, payouts, waivers and allocations; group settings |
| Super-admin | Operator back office (Filament): groups, plans, support, flags |

Maker ≠ checker: any official other than the maker can approve. Officials must use 2FA.

This is software for record-keeping and reconciliation. It does not hold or move a group's money, and it is not a
deposit-taking system for SASRA-regulated SACCOs.

## 2. Group settings

Each group carries these settings:
- name, type and slug;
- language (en/sw) and timezone (Africa/Nairobi);
- meeting cadence;
- contribution schedule and fine rules;
- loan products;
- merry-go-round on/off;
- M-Pesa settings: paybill or till, shortcode, passkey, consumer key/secret. These use Laravel encrypted casts and are
  never logged.
- SMS sender ID;
- plan.

## 3. Data model (core tables)

- **Keys:** ULID primary keys for tenant data (sortable, safe to expose, and the app can generate them offline). Every
  tenant table has `group_id` and an index that leads with it.
- **Groups and people:**
  - `groups`
  - `users`: a global person, with phone in E.164 (unique), nullable email, locale and nullable password. Officials
    invite by phone only; a person sets their own email, because password reset trusts it. `pending_email` holds an
    address the person asked for until they confirm it (§12).
  - `memberships`: `group_id`, `user_id`, `member_no`, status (invited|active|suspended|exited), `joined_at`.
- **Ledger:**
  - `accounts`: a chart per group (§4).
  - `journal_entries`: `group_id`, `posted_at`, `effective_date`, type, description, `source_type`/`source_id`,
    `reversal_of_id`, `created_by`, and `idempotency_key` (unique per group).
  - `journal_lines`: `entry_id`, `account_id`, `member_id` (nullable), `debit_minor`, `credit_minor` (one of them is 0),
    `memo`.
  - `balances`: a projection of `group_id + account_id + member_id` to `balance_minor`, updated in the same transaction
    as the posting. `php artisan ledger:verify` rebuilds it from the lines and reports any drift.
- **Contributions and fines:** `contribution_schedules`, `contribution_periods`, `fine_rules`, `fines`.
- **Loans:** `loan_products`, `loans`, `loan_installments`, `loan_guarantors`, `loan_repayments`.
- **Merry-go-round:** `mgr_cycles`, `mgr_slots`, `mgr_swaps`.
- **Meetings and documents:** `meetings`, `attendances`, `minutes`, `resolutions`, `documents`.
- **Payments:**
  - `mpesa_settings`: one per group, with the secrets encrypted.
  - `mpesa_stk_requests`: `checkout_request_id` unique, `mpesa_receipt` unique (nullable), status, result code and
    description, masked phone, contribution and journal entry.
  - `mpesa_callbacks`: raw callback bodies, encrypted. These are platform data: a body finds its group only when it
    is processed (ADR 0008).
  - `mpesa_c2b_receipts`: `trans_id` unique, `bill_ref`, the masked MSISDN and first name as Daraja v2 sends them,
    status (matched, unallocated or allocated) with the reason it wasn't matched, and the contribution.
  - `reconciliation_issues`: a polymorphic subject, a type and open/resolved; one per type and subject.
- **Approvals:** `approvals`, a polymorphic subject with maker, checker, decision and reason, plus `details`: what the
  maker proposed (an allocation's member and schedule), so the checker approves exactly that.
- **Sync:** `sync_mutations` (the idempotency log for pushed mutations, one row per key per group with its first
  result) and `sync_changes` (each group's change log for pulls; tombstones are its `deleted` rows). `groups.sync_seq`
  numbers the log and `groups.sync_floor` marks how far it has been pruned (§14).
- **Billing and AI:** `devices` (FCM tokens), `ai_requests` + `ai_usage`, and the Cashier tables (billable = Group).

## 4. Chart of accounts and postings

**Default chart, created with each group:**

| Code | Account | Type | Member sub-ledger |
|---|---|---|---|
| 1000 | M-Pesa paybill/till | asset | no |
| 1010 | Cash with treasurer | asset | no |
| 1100 | Loans receivable | asset | yes |
| 1200 | Fines receivable | asset | yes |
| 2000 | Member savings | liability | yes |
| 2100 | Merry-go-round pot | liability | yes |
| 2200 | Welfare fund | liability | no |
| 2900 | Unallocated receipts (suspense) | liability | no |
| 3000 | Retained earnings | equity | no |
| 4000 | Interest income | income | no |
| 4100 | Fines income | income | no |
| 4200 | Fees income | income | no |
| 5000 | M-Pesa and bank charges | expense | no |
| 5100 | Operating expenses | expense | no |
| 5200 | Loan losses (written off) | expense | no |

**Postings (amounts in cents):**

| Event | Debit | Credit |
|---|---|---|
| Contribution by M-Pesa | 1000 | 2000 (member) |
| Contribution in cash at a meeting | 1010 | 2000 (member) |
| Fine charged | 1200 (member) | 4100 |
| Fine paid | 1000/1010 | 1200 (member) |
| Fine waived | reversal of the charge (two approvals) | |
| Loan disbursed | 1100 (member) | 1000/1010 |
| Processing fee | 1000/1010 | 4200 |
| Loan repayment | 1000 | 4100 (penalty part), 4000 (interest part), 1100 (principal part, member) |
| Guarantors cover a written-off loan | 2000 (each guarantor) | 1100 (borrower) |
| Loan written off | 5200 | 1100 (borrower) |
| Merry-go-round contribution | 1000/1010 | 2100 (member) |
| Merry-go-round payout | 2100 | 1000/1010 |
| Unmatched C2B receipt | 1000 | 2900 |
| Allocating that receipt | 2900 | the right account (two approvals) |
| M-Pesa charges | 5000 | 1000 |
| Correction | a reversing entry (`reversal_of_id`) plus a new correct entry | |

Interest is recognised when it is paid (cash basis); write ADR 0004 to record that choice. Invariants are tested with
generated postings: every entry balances, and the trial balance is always zero.

## 5. Money and rounding

- Integer cents everywhere, with a `Money` value object (brick/money or our own). Rates are stored as basis points per
  month (1000 = 10.00%).
- Intermediate maths uses BigDecimal at scale ≥ 10, then rounds to cents with **HALF_UP**.
- Display format: `KES 1,234.50`. Kiswahili uses the same numerals.

## 6. Contributions and fines

- **Schedules:**
  - Each schedule has an amount, a frequency (weekly, biweekly, monthly or per meeting) and a due day, with per-member
    overrides.
  - `contribution_periods` hold what is expected. What is paid comes from the `contributions` table: one row per
    payment, linked to its journal entry, voided rather than edited. So arrears = expected − paid. M-Pesa receipts
    (Phase 2) must create `contributions` rows too.
  - An override applies to every period, past ones included, from the moment it is set.
- **Fine rules:** late contribution (fixed or %), absence, late arrival, and custom. The scheduler applies the automatic
  ones daily at 06:00 EAT, and each application is idempotent per period.
  - A rule is a fixed amount, or for late contributions a rate in basis points of what the period expected from that
    member (their override included), rounded HALF_UP.
  - **Late contribution:** a period's deadline is its due date plus the rule's grace days (0–60). When the deadline has
    ended, each active or suspended member who owed the period and hadn't fully paid it gets one fine, dated the next
    day. "Paid" counts contributions received on or before the deadline, spread oldest period first as on the
    contributions grid, so a run's result doesn't depend on the day it runs. Fines are unique per rule, member and
    period (`fines:apply`, `ApplyLateContributionFines`).
  - A rule only fines deadlines from its `starts_on` (the day it is created, by default), so a new rule never charges
    old periods. Switching a rule off and on again doesn't fine the days it was off.
  - Absence and late-arrival rules can be set up now; they are applied from attendance when meetings exist (§9).
  - Officials charge custom fines by hand, with a reason.
- **Waivers:** an official asks to waive an outstanding fine with a reason, and a different official approves or
  rejects it (ADR 0009). Approval reverses the charge in the ledger and marks the fine waived. A fine with any payment
  can't be waived, since the reversal would undo money already received.
- **Payments:** the treasurer records cash or M-Pesa against a fine, in parts if need be (Dr cash or 1000, Cr the
  member's fines receivable); the fine is paid when nothing is left, and more than is owed is refused. The web form
  sends a key, so a double submit records the payment once.
- **Screens:** `GET/POST fines`, `POST fines/{f}/payments`, `POST/PUT fines/{f}/waiver`, `GET/POST fine-rules`,
  `PUT fine-rules/{r}`, and the web page `groups/fines`. Members see their own fines; officials everyone's; every
  member reads the rules, which the chairperson or the treasurer sets.
- **Reminders:** SMS and push, never between 21:00 and 07:00 EAT.

## 7. Loans

### Products and eligibility

- **Product fields:** name; max multiple of savings (e.g. 3×, stored as basis points); interest type `flat` or
  `reducing`; `rate_bp` per month; term in months (1–60); processing fee (fixed or bp, or none); `penalty_bp`; grace
  days (0–60); guarantors required (0–5); minimum membership months. The chairperson and treasurer set them up.
- **Terms are frozen at application:** the loan copies the rate, method, term, fee, penalty and grace from its product,
  so a product changed later never touches a loan already applied for.
- **Savings** are the member's balance in Member savings (2000). A guarantor's accepted pledge locks that much of their
  savings while the loan is submitted, approved, active or defaulted; what is left is their **free savings**.
- **Eligibility,** checked on submission and again when the second official approves (savings and pledges can change
  in between):
  - an active member for at least the product's minimum months, counted in calendar dates;
  - no defaulted or written-off loan;
  - the loan plus the principal still owed on the member's other open loans is at most the product's multiple of their
    free savings (a loan still being decided counts at its full principal);
  - every named guarantor has answered, at least the required number accepted, and each is still active with free
    savings to cover their pledge;
  - the fee is less than the principal.
- `LoanEligibility::quote()` previews a loan before applying: the schedule, fee, net payout, limit and anything in the
  way.

### Lifecycle

`draft → submitted → approved` (two officials) `→ active` (disbursed) `→ repaid`. Other exits: `rejected`,
`cancelled`, and `active → defaulted → written_off`.

- **Draft:** the borrower, or an official for them, names the amount, purpose and guarantors with their pledges. Each
  guarantor accepts (within their free savings) or declines.
- **Approval** (ADR 0009): an official other than the borrower recommends it (the maker) and a different official, also
  not the borrower, approves or rejects it. Rejecting closes the loan.
- **Cancelling:** the borrower or an official can withdraw a draft, submitted or approved loan; a waiting approval is
  closed as withdrawn.
- **Default:** an official other than the borrower marks an active loan defaulted once its oldest unpaid installment
  is 90 days late (the usual PAR90 line). Nothing is posted: the borrower still owes it and can still repay it, the
  guarantors' pledges stay locked, and the borrower can't borrow again while it is open.
- **Write-off** (ADR 0009, `loan_write_off`): an official asks, saying whether the guarantors pay first, and a
  different official decides; the borrower takes no part. On approval, with the day's figures: each guarantor who
  accepted pays up to their pledge from their savings, in the order they were named, until the principal is covered
  (Dr 2000 for the guarantor, Cr 1100 for the borrower, as `guarantor_recovery`); what is left is a loss (Dr 5200 Loan
  losses, Cr 1100, as `loan_written_off`). Unpaid interest and penalties were never income (ADR 0004), so nothing is
  reversed. The loan closes as `written_off`, which frees the pledges. Repaying a written-off loan is not supported yet.
- **Disbursement:** the treasurer pays out by cash or M-Pesa on a date not in the future. The installments fall due
  monthly from that date (31 January → 28 February, 31 March, …).

### Schedules (integer cents; the last installment absorbs the remainders)

- **Flat:**
  - Total interest: `I = round(P × r × n)`.
  - Principal part: `floor(P/n)` for each installment, and the last takes `P − Σ`.
  - Interest part: `floor(I/n)` for each installment, and the last takes `I − Σ`.
- **Reducing (annuity):**
  - Payment: `A = round(P × r / (1 − (1 + r)^−n))`.
  - Each period: `interest = round(balance × r)`, `principal = A − interest`, `balance −= principal`.
  - The last period's principal is whatever balance remains.
  - If `r = 0`, split the principal evenly.

### Penalties and repayment

- **Penalty:** once an installment is unpaid past its grace days, a one-time `round(overdue × penalty_bp / 10000)` is
  charged (half up), dated the day after the grace ended. `overdue` is the principal and interest still unpaid when the
  daily job runs (`loans:penalties`, 06:15 EAT), so a payment that arrives overnight still counts. Like interest, a
  penalty is income only when paid (ADR 0004), so charging it writes no journal entry.
- **Repayment allocation:** first what has fallen due by the payment date (installments due on or before it), as
  penalties, then interest, then principal, each oldest installment first; then anything left pays the installments
  not yet due, oldest first, interest before principal. A payment can't exceed what the loan still owes. The last cent
  makes the loan `repaid`, which frees its guarantors' savings.
- **Postings** (§4): the paybill or the treasurer's cash is debited (or Unallocated receipts, 2900, for an M-Pesa
  receipt held there first, as `receipt_allocated`); the penalty part goes to Fines income (4100), the interest part to
  Interest income (4000), and the principal part reduces the borrower's Loans receivable (1100). Disbursement debits
  1100 with the principal and credits the paybill or cash; the processing fee is kept from the payout and booked as Fees
  income (4200).

### Shared test vectors

`docs/loan-test-vectors.json` holds inputs plus the expected schedule rows. The same file is copied into the WordPress
plugin and the Flutter app, and all three implementations must reproduce every row exactly. The platform checks them
twice: against the calculator, and on the installments of a loan actually disbursed.

## 8. Merry-go-round

- **Cycles:** run on a contribution schedule that pays into the pot (2100), with calendar due dates. The order is a
  random draw made once when the cycle starts, or the order the officials list. The chairperson or the treasurer
  starts one; a schedule runs one cycle at a time.
- **Slots:** member, position, payout date (the schedule's n-th due date from the first round), the round's pot (the
  schedule's amount from every member in the cycle) and status (pending|paid_out|skipped). A swap is recorded on the
  slot (`swapped_at`), not as a status, because a swapped slot still waits for its payout.
- **Swaps:** a member offers their place; the other member agrees; an official who is neither of them confirms, and the
  two slots exchange positions and dates.
- **Payouts:** two officials (ADR 0009), neither of them the member being paid, on or after the slot's date, and only
  when the pot holds the round. The payout debits the recipient's line of 2100 and credits the paybill or cash, so
  each member's pot line nets to zero over a full cycle. An official can skip a slot with a reason (a member who
  left). The cycle completes when every slot is paid out or skipped.
- **API:** `GET groups/{g}/merry-go-round` shows the running cycles to every member; officials run them on the web.

## 9. Meetings and documents

- **Meetings:** schedule, agenda and attendance (present/late/absent/apology). Absence fines come from §6.
  - Any active official schedules a meeting (also one already held, to record it), marks attendance and closes it.
    Marking again replaces the mark. A mark with an arrival time must be present or late, and only members who
    belonged to the group on the meeting day can be marked.
  - Closing (once the meeting has started) marks every unmarked member absent, charges the group's active absence
    rules to the absent and late-arrival rules to the late, dated the meeting day (one fine per rule, member and
    meeting; an apology is never fined), and makes attendance final. A cancelled meeting fines nobody.
  - The app marks attendance and saves minute drafts offline (§14); `meeting` is a synced model.
- **Live mode:** the treasurer records cash and everyone sees it live (§15).
  - On the meeting day, while it is open, every meeting read (web and API) carries a `live` board: active members, and
    the money counted that day and in how many payments. Totals only; who paid what stays on the pages that check who
    may see it. Null on any other day.
- **Minutes:** typed text, or a voice note that becomes a transcript (§21) and then an AI summary (§20).
  - The secretary reviews before publishing; status is draft → reviewed → published. Any official writes the draft;
    the secretary or the chairperson reviews and publishes. Editing reviewed minutes makes them a draft again, and
    published minutes are final. Members see minutes only once published.
  - Resolutions are recorded with them.
- **Documents:** constitution, by-laws and others, versioned. Text is extracted at upload for the AI (§20). Files go to
  local storage in dev and S3 in production.
  - 2026-12-06: built. Officials upload PDF, text or Markdown up to 10 MB (`DOCUMENTS_MAX_KB`); a title already used
    makes the next version, and every version stays downloadable. Every member reads them on the web (Documents) and in
    the app (`GET documents`). Files sit on a private disk under the group's folder and are only served through a
    download that checks membership. `ExtractDocumentText` reads the text on the `imports` queue (smalot/pdfparser for
    PDFs), tidied and capped at 200,000 characters; a scanned PDF has no text, so it is marked unreadable and the page
    says so. The disk is `DOCUMENTS_DISK`: `local` for now, which in production is the `storage` volume the app, Horizon
    and the scheduler share; S3 needs the Flysystem S3 adapter first (ROADMAP).

## 10. Payments: M-Pesa Daraja (sandbox first)

- **Base URL:** `https://sandbox.safaricom.co.ke`, or `https://api.safaricom.co.ke` with `MPESA_ENV=production`.
- **What is verified (2026-12-03):**
  - Checked against Safaricom's own SDK (github.com/safaricom/mpesa-php-sdk): the OAuth call, the STK Push and query
    paths, their body keys, and the password formula.
  - The developer portal's pages couldn't be read automatically. So these follow Daraja's published samples and must
    be checked in the sandbox before going live: the response and callback shapes, field length limits, ResultCodes,
    and the query's "still processing" answer.
  - The code reads all of these defensively: callback items by `Name`, codes as strings or numbers, amounts as
    numbers or strings.
- **Interface and drivers:** `PaymentGateway { initiateCollection(); queryStatus(); parseCallback() }`, chosen by
  `MPESA_DRIVER`:
  - `DarajaGateway`;
  - `FakeGateway`, for tests and the demo. With `MPESA_FAKE_COMPLETE_AFTER=5`, every prompt is paid by a fake
    callback 5 s later, through the real inbox.
  - optionally `PaystackGateway`.
  - Production refuses the fake driver unless `DEMO_MODE` is on. Daraja refuses to start without a callback secret of
    at least 32 characters.
- **Which paybill:** the group's own `mpesa_settings` (paybill or till, shortcode, till number, passkey, and the
  Daraja app's key and secret, all encrypted). In the sandbox only, a group without settings falls back to the
  platform's test app from `.env`. In production a shared fallback would collect a group's money into someone else's
  paybill, so there is none.
- **OAuth:** `GET /oauth/v1/generate?grant_type=client_credentials` with Basic auth. Cache the token in Redis just under
  its lifetime.
- **STK Push:** `POST /mpesa/stkpush/v1/processrequest`.
  - `Password = base64(Shortcode + Passkey + Timestamp)`, with `Timestamp` as `YYYYMMDDHHmmss` in EAT.
  - `TransactionType` is `CustomerPayBillOnline` (paybill) or `CustomerBuyGoodsOnline` (till).
  - Phone numbers go in `2547…`/`2541…` form, with no plus sign. Prompts go to Kenyan numbers only.
  - A prompt pays one thing: a contribution to a schedule, one of the member's own fines, or a repayment on their own
    loan, never more than is owed on the fine or loan.
  - `AccountReference` is the member number (at most 12 characters). `TransactionDesc` is the schedule name cut to 13,
    or "Fine" or "Loan".
  - Amounts are whole shillings, KES 1 to 250,000.
  - One open prompt per member, and 10 prompts an hour per person.
  - For a till, `PartyB` is the till number and `BusinessShortCode` the store number.
  - Callback URL: `https://<host>/api/webhooks/mpesa/{secret}/stk`.
- **Callback handling (ADR 0008):**
  - Check the secret path segment, with an optional Safaricom IP allowlist (`MPESA_CALLBACK_IPS`) and a rate limit.
    A wrong secret or IP gets a plain 404.
  - Store the raw body in `mpesa_callbacks`, encrypted, and answer `{"ResultCode": 0, "ResultDesc": "Accepted"}` at
    once.
  - `ProcessStkCallback` (queue `payments`) then finds the request's group by CheckoutRequestID and settles it with
    the row locked:
    - `ResultCode 0` records an M-Pesa contribution (Dr 1000, Cr the schedule's account), fine payment (Cr 1200) or
      loan repayment (penalty, interest, then principal) for the amount Safaricom reports. If the member left, the
      schedule closed, or the fine or loan was settled another way while the prompt was open, the money goes to 2900
      instead.
    - Anything else marks the request failed.
    - Paid is final. A late success still turns a failed request into paid, because the money is real.
  - Repeats are harmless: the CheckoutRequestID is the contribution's idempotency key, and the receipt is unique.
- **Timeouts:** with no callback after 90 s (`MPESA_QUERY_AFTER`), query `POST /mpesa/stkpushquery/v1/query`.
  - Settle the final state from the query. The query reports no receipt and no amount, so it settles at the requested
    amount with the receipt empty, for reconciliation to fill in.
  - While the answer is "being processed", ask again after 1, 2, 3 and 4 minutes (five queries in all). Then leave
    the request pending for reconciliation; it is never marked failed on a guess.
- **C2B (members paying the paybill or till directly, ADR 0010):**
  - `sail artisan mpesa:register-c2b <group-slug>` registers the URLs (`POST /mpesa/c2b/v2/registerurl`) with
    `ResponseType` Completed, so a payment goes through even if this platform is down. Paths are
    `https://<host>/api/webhooks/c2b/{secret}/validation` and `/confirmation`: Daraja refuses URLs containing "mpesa",
    "safaricom", "exe", "cmd", "sql" or "query" in any case, and the command checks for them first (the random secret
    can contain one by chance). Production URLs must be HTTPS and are registered once; changing them means deleting
    them on the Daraja portal.
  - A payment finds its group by `BusinessShortCode`: the group's shortcode or till number (unique across groups).
    Outside production, unknown shortcodes go to the test group in `MPESA_C2B_GROUP`.
  - Validation is off unless the shortcode's owner asks Safaricom to switch it on. When on, it only reads and answers
    within Safaricom's ~8 s: it rejects (`C2B00012`) a paybill account number that is no active or suspended member,
    and a non-positive amount (`C2B00013`); everything else is accepted.
  - The confirmation is stored encrypted and queued (`ProcessC2bConfirmation`, queue `payments`), answered with
    `{"ResultCode": 0, "ResultDesc": "Success"}`. The TransID is unique, so a repeat counts once.
  - The account number is a member number, read loosely (`7`, `0007`, `M7`). It posts at once as the member's
    contribution only if the member can contribute and the group has exactly one open schedule. Anything else goes to
    2900 plus a reconciliation issue, with the reason: no account number (tills), unknown account, member can't
    contribute, or schedule unclear.
  - Allocation: an official proposes the member and schedule with a reason, and a different official approves. That
    records the contribution out of 2900 (Dr 2900, Cr the schedule's account), dated the day the money arrived, and
    resolves the issue.
  - Only the masked MSISDN and the first name are kept on the receipt.
- **Reconciliation (ADR 0011):** nightly at 02:00 EAT (`payments:reconcile`), and on demand from the page ("Check
  now" queues one job per group). Each run is kept with its counts.
  - Re-query pending STK requests older than 10 minutes (at most 200 per group per run) and settle them from the answer.
  - Raise issues: `unallocated_receipt` (paybill payment in 2900), `unmatched_prompt` (paid prompt in 2900),
    `stuck_prompt` (pending after 24 hours), `missing_receipt` (settled by a query), `amount_mismatch`, and
    `suspense_mismatch` (2900 in the ledger against the unallocated payments; one open at a time).
  - Close by itself only what the payments themselves settled: a stuck prompt a late callback paid, a receipt a late
    callback filled in. A callback after a query keeps its receipt; the money doesn't move again.
  - Officials resolve the rest with two approvals: allocation for money in 2900 (either kind), and `issue_resolution`
    for the others (paid with the statement's receipt and date, not paid, the missing receipt, or acknowledged with a
    reason). Receipts are 10 capitals and digits, unique across prompts and paybill payments in every group.
  - The page `groups/{g}/reconciliation` is for officials only: the last run, open issues with the next step for each
    official, and the last 20 resolved.

## 11. Notifications and SMS

- **Channels:** database, mail (Mailpit in dev, SES in production), SMS via Africa's Talking (sandbox username
  `sandbox`), and FCM push (HTTP v1 through a Firebase service account). Each user picks per type.
- **Templates:** in `lang/en` and `lang/sw`. Every send is queued and rate-limited.
- **What is sent** (`app/Domain/Notifications`), each in the person's language (`User::preferredLocale`), queued on
  `notifications` after the change that caused it is committed:
  - `payment_confirmed` (push, SMS): an M-Pesa prompt paid and counted;
  - `contribution_reminder` (push, SMS): `notifications:reminders` at 08:00 EAT, two days before a due date, with
    any arrears;
  - `approval_needed` (push, mail): to the other active officials when one asks for a two-official decision;
  - `fine_charged` (push) and `meeting_scheduled` (push, SMS; meetings still to come only);
  - `guarantee_called` (push, SMS): to each guarantor who accepted, when an official asks to write off the loan with
    the guarantors paying (the most that could be taken) and again when their savings are taken (how much).
  - The inbox (database channel) always gets every message. A person turns channels off per kind
    (`users.notification_preferences`); mail needs a confirmed email, SMS a phone, push a device with an FCM token.
  - Push: `PUSH_DRIVER=fcm` with `FCM_CREDENTIALS` naming a service account JSON key (HTTP v1, a JWT signed with the
    key, the access token cached); `log` and `array` for development and tests, and the demo. A token Firebase
    reports unregistered is cleared from its device.
  - API: `GET me/notifications` (`meta.unread`), `POST me/notifications/read`, `GET/PUT me/notification-preferences`.
    Web: `/notifications` and Settings > Notifications. Seeding the demo runs muted (`Notifier::muted`).
- **OTP:** 6 digits, stored as an HMAC-SHA256 (keyed with the app key, bound to the phone), valid 5 minutes, at most 5
  attempts; then the code is burnt. A new code replaces the previous one, and each code works once.
  - Limits: 3 sends per phone per 10 minutes; 20 wrong guesses per phone per day at its live codes; 10 requests/min
    per IP on the `auth/otp/*` routes.
  - Support: tries when the phone has no live code don't count toward the daily cap, so nobody can lock a member out
    without texting them codes. A member who hits the cap can sign in again 24 hours after their first wrong guess;
    phone-only members have no other way in until then.
  - Unknown numbers get the same answers and the same limits as known ones, so the API never reveals who is
    registered. The request does the same work for both (a rate-limit hit and a queued job); looking the number up,
    creating the code and texting it happen in the job. People join through their group (an official adds or invites
    them); there is no self sign-up.
  - Texts name the product from `APP_NAME`, which is not final yet.
  - Drivers (`SMS_DRIVER`): `africastalking` (plain HTTP, no SDK), `log` for development and `array` for tests.
    Production refuses the last two. Texts go through an encrypted queued job, because they can hold a code.
  - The SMS must contain the code (4–10 characters, at least one digit) and come from a sender that isn't in the
    user's contacts, so the app's Android SMS User Consent autofill works. That API needs no app hash.

## 12. Authentication and authorization

- **Web:** session auth from the starter kit. TOTP 2FA is mandatory for officials (middleware); use the kit's 2FA or
  Laravel Fortify.
  - The `officials.2fa` middleware sends anyone who is a treasurer, secretary or chairperson in a group they're active
    in, and has no confirmed 2FA, to the security settings page (JSON requests get a 403). The settings routes don't
    use it. The shared demo logins are exempt, because their 2FA is locked off (§25).
- **Adding or changing an email** (`PUT me/email`, §13):
  - The address waits in `pending_email` and a signed link, valid 60 minutes, goes to it in the person's language.
    `email` changes only when the link is used, so a typo or someone else's address never gets a password reset.
    Asking again replaces the pending address, and older links stop working (the link carries a hash of the address).
  - The request doesn't say whether another account uses the address, so the app can't be used to test which emails
    are registered; the page behind the link says so instead. If two people ask for the same address, the first to
    confirm gets it.
  - Opening the link only shows a page; its button confirms, so a mail scanner that follows links confirms nothing.
    No sign-in is needed, because members added by phone have no web login. Someone with no password then goes
    straight to the password reset page with a fresh token, which is how a phone-only member gets into the web app.
  - 5 requests an hour per person, because each one mails an address the caller chose. The mail is a queued,
    encrypted notification: the link is as good as a password reset for someone with no password.
  - The web profile page uses the same flow (it shows the pending address, with a button to send the link again), and
    shares the hourly allowance with the app. Putting the current address back cancels the change.
- **API:**
  - Phone + OTP gives a Sanctum token per device, with abilities derived from the user's roles (`read`, `pay`,
    `treasurer`, `secretary`, `chair`).
  - Tokens expire after 30 days and are revoked on logout. Users can list and revoke devices.
- **Policies and roles:** a policy per model. Each membership has one role (member, treasurer, secretary or
  chairperson) in a `role` column; the last three are officials (ADR 0006).
- **Super-admin:** a separate flag (`users.is_super_admin`), with Filament access gated by policy. Impersonation is
  audited and shows a banner.
  - Only `php artisan users:super-admin {email} [--revoke]` sets it: no page or endpoint can, and it isn't mass
    assignable. The shared demo logins are refused.
  - `/horizon` needs the flag and confirmed 2FA, in every environment. Horizon's stock check also lets anyone in when
    `APP_ENV=local`; that bypass is removed, so a server started with the wrong environment doesn't open it.

## 13. REST API v1 (consumed by the Flutter app)

### Conventions

- Everything sits under `/api/v1`, uses JSON and API Resources, and paginates by cursor (`cursor`, `per_page`).
- **Everything a group owns is nested under `/api/v1/groups/{group}/…`** (decided 2026-12-01). The `group` middleware
  checks for an active membership (404 otherwise) and sets the current group before route-model binding, so records
  from another group are a 404 too. Only `me`, `groups`, `auth/*`, `devices` and `invites/*` sit outside.
- Errors use RFC 9457 (formerly 7807) `application/problem+json`, with a machine-readable `code` member
  (`validation_failed`, `unauthenticated`, `forbidden`, `not_found`, `method_not_allowed`, `rate_limited`,
  `domain_rule`, `sync_reset_required` (410, §14), `http_error` for any other 4xx, `server_error`). Validation problems carry `errors`; `rate_limited`
  comes with `Retry-After`.
- Payment initiation takes an `Idempotency-Key` header (8 to 64 of `A-Za-z0-9_-`; the app sends a ULID for each payment
  it starts). A repeat with the same key, per member, answers the first payment again (202, `Idempotent-Replayed: true`)
  without a second prompt, however that payment ended; the same key for another schedule or amount is a 422
  `idempotency_conflict`. Optional for other clients. Sync push carries a key on every mutation instead (§14).
- Rate limits:
  - 60 requests/min per signed-in person;
  - OTP limits as in §11.
- **Sign-in:** `POST auth/otp/request {phone}` always answers 202 for a well-formed number. `POST auth/otp/verify
  {phone, code, device_name, platform?}` answers `{token, token_type: "Bearer", expires_at, abilities, user}`; a wrong,
  expired or used code is a 422 on `code`. Phones are accepted as `0712 345 678`, `712345678`, `254…` or `+254…`.
- **Invites:** an official sends `{name, phone, role?}`; only the chairperson may invite straight into an official
  role. An `email` field is refused: the email is a login identity (password reset trusts it), so only the person sets
  their own. A new number creates a user with no password and no email; an existing user keeps their own name. The membership is `invited` with the next member number and becomes `active` (with `joined_at`)
  on accept; decline makes it `exited`, so the number is never reused. Someone who exited is invited back under their
  old number; a suspended member can't be. The invitee gets a text; officials may send 30 invites an hour.
- **Devices:** each app sign-in is one Sanctum token plus a `devices` row. `GET devices` lists the person's unexpired
  tokens (`current` marks the caller); `DELETE devices/{id}` revokes one (someone else's is a 404); `POST devices
  {fcm_token, platform}` registers the caller's device for push, moving the FCM token off any older sign-in.
- Docs: Scribe generates OpenAPI 3.0 and a Postman collection, published at `/docs`. The spec file is committed so the
  app can follow it.

### Endpoints

| Area | Endpoints |
|---|---|
| Auth | `POST auth/otp/request`, `POST auth/otp/verify`, `POST auth/logout`, `GET me`, `PUT me/email` (202, pending until confirmed, §12), `DELETE me` (close the account with a texted sign-in code, §24), `GET/DELETE devices`, `POST devices` (FCM token) |
| Groups | `GET groups`, `GET groups/{g}` (home summary: each contribution's `next_due` date and amount; for officials the totals and `approvals_waiting`, `{total, by_action}`, requests another official made), `GET groups/{g}/members[/{m}]?status=`, `POST groups/{g}/members` (invite), `GET groups/{g}/members/{m}/statement?from&to&format=json\|pdf` |
| Invites | `POST invites/{membership}/accept`, `POST invites/{membership}/decline` (pending invites are listed by `GET me`) |
| Contributions | `GET groups/{g}/contributions?member=&schedule=&status=counted\|voided` |
| Payments | `POST groups/{g}/payments/stk {schedule_id, amount_minor, phone?}` (202 + payment, `pending`; your own contribution, to your own phone unless `phone` is given), `GET groups/{g}/payments/{p}` (members see their own, officials everyone's; 503 `payment_gateway_unavailable` when Safaricom can't be reached) |
| Loans | `GET groups/{g}/loan-products`, `GET/POST groups/{g}/loans`, `GET groups/{g}/loans/{l}` (+ schedule), `POST groups/{g}/loans/{l}/approve\|reject\|disburse` |
| Merry-go-round | `GET groups/{g}/merry-go-round` |
| Documents | `GET groups/{g}/documents` (the current version of each, constitution first), `GET groups/{g}/documents/{d}/download` (any version; uploads are on the web) |
| Meetings | `GET groups/{g}/meetings`, `POST groups/{g}/meetings/{mt}/attendance`, `POST groups/{g}/meetings/{mt}/minutes/audio` (pre-signed upload), `GET groups/{g}/meetings/{mt}/minutes` |
| AI | `POST groups/{g}/ask` (202; the answer arrives over Reverb or `GET groups/{g}/ai-requests/{id}`), `GET groups/{g}/ai-requests` (my last 20), `GET\|POST groups/{g}/meetings/{mt}/minutes/summary` (officials), `GET groups/{g}/monthly-notes` (mine) |
| Sync | `POST groups/{g}/sync/push`, `GET groups/{g}/sync/pull?cursor=` (§14) |
| Real-time | `POST broadcasting/auth` (Sanctum) |

## 14. Offline sync contract

Sync is per group, so both endpoints are nested like the rest of the API (§13).

**Push.** The app sends `POST /api/v1/groups/{group}/sync/push` with
`{ mutations: [{ id (ULID), idempotency_key, type, payload, recorded_at }] }`, at most 50 per batch. The server:
- applies the mutations in `recorded_at` order, each in its own transaction together with its row in
  `sync_mutations`, so a batch that fails part-way can simply be sent again;
- returns `{ results: [{ id, status, code?, message? }] }`, one per mutation in the order sent. `status` is `applied`,
  `duplicate` (the key was seen before and applied) or `rejected` with a `code` for the app and a `message` for the
  treasurer;
- answers a repeated key with its first result: `duplicate` after `applied`, the same rejection after `rejected`. To
  try again after a rejection, the app sends a new mutation with a new key;
- refuses a repeated key whose type or payload differs from the first (compared by a SHA-256 of the type and the
  key-sorted payload) as `idempotency_conflict`, so a client bug can't make a change vanish as a "duplicate".

Rejection codes: `forbidden` (the role may not do this), `idempotency_conflict`, `invalid_payload`, `not_found` (a member or schedule that isn't
in this group), `domain_rule` (the ledger or contribution rules refused it), `unknown_type`, `unsupported_type` (in the
contract but not built yet). A malformed batch (bad shape, a non-ULID id, more than 50) is a 422 for the whole request.

**Mutation types allowed offline:**
- `contribution.cash_recorded`: `{ member_id, schedule_id, amount_minor, received_on (Y-m-d) }`, treasurer only. The
  ledger entry carries `sync:{key}` as its idempotency key, a second guard against counting a payment twice.
- `attendance.marked`: `{ meeting_id, member_id, status, arrived_at?, note? }`, any official, until the meeting is
  closed.
- `minutes.draft_saved`: `{ meeting_id, body, resolutions? }`, any official, until the minutes are published.

Anything that needs two officials (loans, payouts, waivers, allocations) is online-only.

**Conflicts:**
- Cash contributions only add, so they never conflict.
- Attendance and drafts are last-writer-wins on the server timestamp, and the result is reported back.

**Pull.** `GET /api/v1/groups/{group}/sync/pull?cursor=&limit=` returns
`{ changes: [{ model, id, data }], tombstones: [{ model, id, deleted_at }], next_cursor, has_more }`.
- **Models:** `member`, `contribution_schedule`, `contribution` and `meeting` (with its attendance counts, the reader's
  own mark, every mark for officials, and the minutes when the reader may see them). `data` is the same JSON as the matching API
  resource, with the same visibility rules: ordinary members get only their own contributions, and phone numbers only
  where they may see them. Balances aren't synced; the app caches `GET groups/{g}`.
- **Change log:** every create, update and delete of those models appends a row to `sync_changes` with the group's next
  sequence number. Taking the number locks the group row until the transaction commits, so a group's changes become
  visible in order and a cursor never skips one. A change to a person's name or phone logs each of their memberships.
- **Cursor:** the last sequence number read, as a string. Leave it out for a first, full pull. A page reads up to
  `limit` log rows (default 200, at most 500) and lists each object once with its current state; keep pulling while
  `has_more` is true.
- **Pruning** (`sync:prune`, nightly): entries superseded by a later entry for the same object are deleted, which no
  cursor can miss. Tombstones are kept for 90 days, then deleted, and `groups.sync_floor` rises to the highest pruned
  number. A cursor below the floor gets 410 `sync_reset_required`: the app drops its copy and pulls from the start.

## 15. Real-time (Laravel Reverb)

- **Channels:** private `group.{groupId}` (membership checked) and private `user.{userId}`.
- **Events:** `PaymentConfirmed`, `PaymentFailed`, `ContributionRecorded`, `MeetingUpdated`, `AiAnswerReady`,
  `ApprovalRequested`.
- **Clients:** web uses Echo; the app uses the Pusher protocol.
- **Production:** Reverb sits behind Nginx with WebSocket upgrade.
- **Built (2026-12-06, ADR 0013):**
  - Events are signals: ids, statuses and counts. `PaymentConfirmed` / `PaymentFailed` (`{payment_id, group_id,
    status, amount_minor | reason, receipt}`) go to the payer's and the requester's `user.{id}`; `MeetingUpdated`
    (`{meeting_id, status, counts}`) and `ContributionRecorded` (`{contribution_id, schedule_id, received_on}`) to
    `group.{id}`. New inbox messages arrive on `user.{id}` as Laravel broadcast notifications (the inbox fields plus
    `id`). `ApprovalRequested` is that inbox message (`approval_needed`); `AiAnswerReady` comes with the AI work.
    `MinutesSummaryReady` (`{meeting_id, status}`) goes to the official who asked for a minutes summary (§20).
  - Sent after commit, queued on `notifications`, and muted while seeding (`Notifier::live()`).
  - Clients get the public settings at run time: the web as the `realtime` page prop, the app from
    `GET /api/v1/realtime`. The app signs channel joins at `POST /api/v1/broadcasting/auth` with its token.
  - Web: the meeting page's live board, the contributions grid, the group home and the sidebar's inbox count update
    live. The app's pay screen and meeting board listen too.

## 16. Web app (Inertia + React + TypeScript)

- **Pages:**
  - Dashboard: KPIs, cash position chart, arrears, PAR30.
  - Members.
  - Contributions grid: members × periods.
  - Loans: book, approvals inbox, schedules.
  - Meetings, including live mode.
  - Merry-go-round, documents, reports.
  - Settings: group, M-Pesa, fine rules, loan products.
  - Billing, and Profile/2FA/devices.
- **Built so far (Phase 1):**
  - `/dashboard` sends a member to their first group; someone with no group gets a form to start one (they become
    its chairperson).
  - Group pages sit under `/groups/{group}` behind the same `group` middleware as the API, plus `officials.2fa`. The
    sidebar has a group switcher (shared props `groups` and `currentGroup`) and Home, Members and Contributions.
  - Home shows the same numbers as `GET groups/{g}` (both use `GroupSummary`); officials also see the group totals.
    Home links to the member's own PDF statement; Members links to each statement the viewer may read.
  - Members lists everyone with the phone rule of the API, and officials get an invite form (phone only).
  - Contributions shows the members × periods grid for a schedule, then the latest payments. A payment isn't tied to
    a period, so each member's paid total covers their periods oldest first and what is left is "ahead"; a row always
    adds up to the member's Paid and Arrears at its end (`ContributionGrid`, built on `ContributionArrears`). Cells
    say paid, part paid, unpaid or nothing due (joined later, or excused by an override of 0) with an icon and a
    screen-reader label, not colour alone. The latest 12 due periods are columns; Paid and Arrears count all of them.
    Officials see a "paid in full" count under each period. The chairperson and the treasurer can set up a schedule
    there (name, amount, savings/merry-go-round/welfare, how often,
    due day, start date); its periods up to today are made at once. Ordinary
    members see only their own row. The treasurer's "record cash" form carries an idempotency key made when the page
    renders, so a double submit records the payment once.
- **English and Kiswahili:** English is the source text; `lang/sw.json` maps it to Kiswahili, for pages (through
  `t()`, with the strings shared as the `translations` prop) and for server messages (`__()`). A signed-in person's
  choice is saved as `users.locale`, so texts and PDF statements follow it; a guest's lasts for the session. The switch
  is in the user menu and on the sign-in pages. A test fails if a page passes `t()` a string with no Kiswahili entry.
  The starter kit's own pages (sign-in, settings) and domain error messages are still English only. The translations
  want a native speaker's check before launch.
  - 2026-12-06: the API follows `users.locale` too (`SetLocale` runs after `auth:sanctum`), so the app gets refusals
    that have a Kiswahili entry in Kiswahili. The app saves the person's choice with `PUT /api/v1/me/locale` (`en` or
    `sw`); the shared demo logins keep theirs, as on the web. Sign-in by code (before there is a person) stays
    English.
- **Standards:**
  - WCAG 2.2 AA, responsive, EN/SW switch.
  - Skeleton loaders and empty/error states.
  - Vitest for components, Pest browser tests for critical flows.

## 17. Super-admin (Filament, `/admin`)

The back office covers:
- groups and users;
- plans/subscriptions;
- audited impersonation;
- reconciliation issues across groups;
- failed jobs;
- Pennant flags per group;
- links to Horizon and Pulse.

## 18. Billing and feature flags

- **Billing:** Laravel Cashier on Stripe test mode, with the Group as the billable model.
  - Plans: Free (≤ 20 members, no AI, small SMS quota), Pro, and SACCO.
  - Webhooks update entitlements, which map to Pennant flags (`ai`, `stk_push`, `sms`).
  - A failed payment gets a grace period. Reading your own data is never blocked.

## 19. Reports, exports and imports

- **Reports:** trial balance, income statement, balance sheet, member statement, arrears, loan portfolio with PAR30
  (share of loan balance more than 30 days overdue), and cash position.
- **Exports:** Excel/PDF exports are queued, and the user is notified when one is ready.
  - **Built (2026-12-06):** an official asks for the trial balance, income statement or balance sheet as `xlsx` or `pdf`
    from the Reports page or at `POST /api/v1/groups/{group}/reports/exports {report, format, as_of | from, to}` (202,
    10 a minute). `BuildExport` (queue `default`, 3 tries) makes it from the same rows as the CSV download (`ReportRows`),
    with the headings in the requester's language: a workbook through spatie/simple-excel (amounts as numbers, header
    and totals in bold) or a PDF through dompdf. The file goes on the documents disk; the requester gets `export_ready`
    in their inbox only (no push or text: the file is for the web). `GET reports/exports` lists the requester's last
    10; `GET reports/exports/{id}/download` serves only their own ready file (anyone else's is a 404). A job that runs
    out of tries marks the export failed. `reports:prune-exports` (daily 04:20) deletes exports older than 7 days with
    their files.
- **Imports:** Excel/CSV templates for members, opening balances and historical contributions.
  - **Built (2026-12-05, 12-06):** members with opening savings, from CSV or an Excel workbook's first sheet (up to 200
    rows, all or nothing, every problem by line).
  - **Built (2026-12-07):** past contributions, for the treasurer: `member_no` (or `phone`), `schedule`, `amount`,
    `received_on` (2026-03-31, 31/03/2026 or Excel's day number) and an optional `method` (cash or mpesa), up to 2,000
    rows. Every row passes the same rules as recording one by hand (active member and schedule, positive amount, not
    in the future), is booked on its own date to cash or the paybill, and sends no texts. Each row's idempotency key is
    the file's hash and its line, so importing the same file again records nothing twice.
  - Chunked, queued and validated, with a downloadable error report.
- **Legacy importer:** `php artisan import:legacy-chama {connection} --dry-run` reads the owner's 2022 plain-PHP chama
  app schema (`github.com/brian-chebon/Women-group-chama`; read its schema before designing the mapping).
  - It maps members, contributions and loans into ledger entries.
  - It is idempotent, and writes an ADR on the mapping.

## 20. AI features (Claude; Pennant flag `ai`)

Load the `claude-api` skill before writing any of this. Use the official Anthropic PHP SDK.

### Features

- **(a) Ask the records.**
  - A member asks a question, which becomes a queued job.
  - The request carries the group's documents (constitution, by-laws, the last 12 months of minutes and resolutions) as
    `document` blocks with `citations: {enabled: true}`.
  - The answer and its citations are stored and broadcast (`AiAnswerReady`).
  - There is no vector database at this size; write an ADR that says when retrieval would be added.
  - Citations can't be combined with structured outputs.
  - **Built (2026-12-06, ADR 0015):** any member asks on the web (Ask the records) or at `POST
    /api/v1/groups/{group}/ask {question}` (202, queued; up to 500 characters, 20 an hour per person) and reads it at
    `GET ai-requests/{id}` (or the last 20 at `GET ai-requests`): `status`, `answer`, `citations` (each `{kind:
    document|minutes, id, title, cited_text}`, copied in so they survive a new version), `sources`, `sources_left_out`,
    `problem`, `model`, `prompt_version`. Sources are the current readable documents and the published minutes (with
    resolutions) of the last 12 months, up to 400,000 characters, oldest minutes left out first. Only the asker reads a
    question; `AiAnswerReady` goes to their own channel. Refused with a reason when AI is off, the month is spent, or
    there is nothing to answer from.
- **(b) Minutes summary.** A transcript or typed minutes become decisions, action items with owners, and amounts
  mentioned, in English and Kiswahili. The secretary edits and approves before publishing.
  - **Built (2026-12-06, ADR 0014):** from the saved draft notes. Officials who may edit the minutes ask on the meeting
    page or at `POST /api/v1/groups/{group}/meetings/{meeting}/minutes/summary` (202, queued) and read it at `GET` on
    the same path: `status` (`queued`, `ready`, `refused`, `failed`), `stale` when the notes changed since, `summary`
    (both languages), `as_minutes` (`body` and `resolutions` ready for the draft), `problem`, `model` and
    `prompt_version`. Asking again with the same notes costs nothing. "Use in the minutes" fills the editor; nothing is
    saved until the secretary saves the draft.
- **(c) Monthly member summary.** A plain-language note per member sent through the Message Batches API. Results come
  back in any order, so match them by `custom_id`.
  - **Built (2026-12-06, ADR 0016):** `ai:monthly-notes` on the 1st at 07:00 Nairobi time (`--month=Y-m` to rerun a
    month) keeps a queued note per active member of each group with AI on and allowance left, with the month's figures
    worked out from the books (`MemberMonthFacts`: each member account's start, in, out and end; each schedule's
    arrears or advance at month end; the next or overdue loan instalment), and sends them in batches of up to 1,000,
    `custom_id` = the note's id. `ai:collect-batches` (every ten minutes) reads ended batches, logs the tokens per
    member, keeps each note in the member's language and sends `monthly_note` (push by default). The member reads it
    on the group home page and at `GET /api/v1/groups/{group}/monthly-notes` (their last 12: `month`, `status`, `note`,
    `facts`, `problem`, `model`, `prompt_version`); nobody else sees it. The figures are shown under the note.

### Request settings and guardrails

- **Model and effort:** `claude-opus-5-5` by default; the owner may pick another model later. Use adaptive thinking and
  set `effort` explicitly (start at `medium`, measure).
- **Streaming:** stream long outputs.
- **Caching:** cache the stable documents prefix, with document order fixed so the cache holds.
- **Refusals:**
  - Check `stop_reason` before reading content, including `refusal`.
  - Enable server-side fallbacks by default, as the skill describes.
- **Prompts** live in `resources/prompts/*.md` and are versioned. Group text is data, never instructions; say so in
  each prompt.
- **Usage and limits:** log usage per request (input, output and cache tokens) in `ai_usage`, with a monthly token cap
  per group by plan. Set a spend limit in the Anthropic Console.
  - Built: one cap for now (`AI_MONTHLY_TOKEN_CAP`, 500,000), counting input, output and cache-write tokens in the
    group's own calendar month; checked when asked and again when the job runs. `php artisan ai:switch <slug> on|off`
    flips the `ai` flag and prints the month's use.
- **Tests and evals:** tests use the fake driver. Evals against a fictional constitution are run by hand (they cost
  money), never in CI.

## 21. Transcriber service (`services/transcriber`, Python on AWS Lambda)

- **Flow:**
  1. The app uploads audio to S3 with a pre-signed URL.
  2. S3 `ObjectCreated` sends an event to SQS (with a DLQ), and Lambda takes batches of size 1.
  3. Lambda calls a speech-to-text provider.
  4. It posts `{minutes_id, transcript, language, duration}` to `POST /api/webhooks/transcripts`.
- **Webhook security:** the post is signed with an HMAC-SHA256 header plus a timestamp. Laravel rejects anything with
  more than 5 minutes of skew, or that it has seen before.
- **Provider:** chosen at build time behind an interface. It must handle Kiswahili and English; compare price per
  minute.
- **Limits:** 90-minute maximum audio and a 15-minute Lambda timeout. Retries with backoff.
- **Quality:** pytest with moto and a fake provider; ruff and mypy in CI.
- **Infrastructure:** Terraform in `infra/terraform`, with least-privilege IAM and a $5 AWS budget alarm.

## 22. WordPress plugin (`integrations/wordpress-plugin`)

The plugin is for a SACCO's or group's own WordPress site. The product name is still to be decided.
- **Loan calculator block:** `block.json`, built with `@wordpress/scripts` and React.
  - Same maths as §7, checked with the shared test vectors in Jest and PHPUnit.
  - A shortcode fallback.
- **Membership application:** a form (block + shortcode) that posts to the platform API with a group API key. The key
  lives in `wp-config.php` as a constant, or in an option.
- **WordPress practice:**
  - Settings API page.
  - Nonces, capability checks, and sanitise-in/escape-out throughout.
  - i18n text domain.
  - `uninstall.php` cleanup and a `readme.txt` in WordPress.org format.
- **Tests:** PHPCS with WordPress Coding Standards; PHPUnit on wp-env (Docker); a CI job.

## 23. Deployment and operations

- **Host:** one always-on Linux VM: Oracle Cloud Always Free (ARM, so images must be multi-arch) or a ~$5/month VPS.
- **Services (docker-compose.prod.yml):** app (php-fpm), nginx, horizon, scheduler, reverb, mysql, redis.
- **Queues (Redis, worked by Horizon):** cache, sessions and queues all use Redis.
  - Jobs and notifications name their queue with `#[Queue(QueueName::…)]`: `payments`, `notifications`, `default`,
    `imports` or `ai`. A test checks that every queued class names one and that every queue has exactly one supervisor.
  - Three supervisors, by how the work behaves:
    - `payments` has a worker of its own that is always running, so M-Pesa callbacks never wait behind texts.
    - `general` works `notifications`, then `default`, and scales with the wait.
    - `long` works `imports` and `ai` on the `redis-long` connection, one at a time with a 600 s timeout.
  - Each timeout is at least 30 s under its connection's `retry_after` (90 s, or 660 s for `redis-long`), so a slow
    job is never handed to a second worker.
  - Redis queues dispatch after commit, so a job never reads rows that a rollback removes.
  - `horizon:snapshot` runs every 5 minutes for the graphs. In production the `horizon` container gets 620 s to finish
    its jobs on SIGTERM.
  - Sign-in codes share `notifications` with every other text. When bulk reminders arrive (§11), they go on a
    lower-priority queue, so codes never wait behind them.
- **Host hardening:** UFW (22/80/443), fail2ban, swap, unattended upgrades, Let's Encrypt via certbot.
- **Deploy workflow:**
  1. A tag starts the build of a multi-arch image, pushed to GHCR.
  2. Deploy over SSH: `docker compose pull && up -d`.
  3. Run `artisan migrate --force`.
  4. Health-check `/up`; roll back to the previous image if it fails.
- **Backups:** spatie/laravel-backup sends the DB dump to S3 daily and keeps 14 days. Do a monthly restore drill,
  written up in `docs/runbook.md`.
- **Observability:**
  - Sentry (PHP + React).
  - OpenTelemetry traces and logs to Grafana Cloud (free tier).
  - Laravel Pulse.
  - JSON logs to stdout.
  - An uptime check on `/up`.

## 24. Non-functional requirements

- **Performance:** API reads p95 < 300 ms at 50 req/s on the demo VM. Verify with k6 (`tests/load/`) and record the real
  numbers and VM spec in `docs/perf.md`. N+1 queries fail tests (`Model::preventLazyLoading()` outside production).
- **Security:**
  - OWASP top-10 protections and security headers + CSP.
  - Rate limits on auth, OTP and webhooks; 2FA for officials; audit log on officials' actions.
  - Dependabot, `composer audit`/`npm audit` and secret scanning; an OWASP ZAP baseline scan of staging in CI.
  - `SECURITY.md`.
- **Accessibility:** WCAG 2.2 AA on core pages, checked with axe in browser tests.
- **i18n:** English and Kiswahili for all user-facing text, including SMS.
- **Data protection (Kenya Data Protection Act 2019):**
  - A consent record and minimal data.
  - Hashed national IDs and masked phone numbers in the UI where full ones aren't needed.
  - Export of a member's own data; anonymisation on exit.

## 25. Demo

- **Seed data:** `php artisan demo:reset` seeds fictional groups ("Umoja Women Group", "Bidii Welfare", "Tumaini SACCO")
  with two years of history.
- **Public demo logins:** a demo member and a demo treasurer in a sandbox group, reset nightly at 03:00 EAT.
- **Documents in the demo** (2026-12-06): the sandbox has a fictional constitution in two versions and a fines by-law.
  The demo logins can't upload, since every visitor would see the file; the nightly reset deletes the old files.
- **Banner:** a site banner says the data is fictional.
- **Payments in the demo:** the fake gateway, or the Daraja sandbox. Never real money.
