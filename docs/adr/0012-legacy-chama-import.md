# 0012. Importing the 2022 chama app: members and opening savings only

- **Status:** accepted
- **Date:** 2026-12-05

## Context

Before this platform, the group's records lived in a plain-PHP app written in 2022
([brian-chebon/Women-group-chama](https://github.com/brian-chebon/Women-group-chama)), built on a gym-booking template.
Its MySQL schema (`loginsystem.sql`) still carries the template's names:

| Table | What it holds in the chama app | Columns |
|---|---|---|
| `doctorapp` | Members | `fname`, `lname`, `email`, `contact` (the member's number, the primary key), `docapp` (their mentor) |
| `payment` | Money members paid in | `Payment_id`, `Amount` (whole shillings), `customer_id` (→ `contact`), `payment_type` (`cash`, `card`, `cheque`) |
| `package` | Loan types | `Package_id`, `Package_name`, `Amount` (the most that can be borrowed) |
| `trainer` | Mentors | `Trainer_id`, `Name`, `phone` (an `int`: most values overflowed to 2147483647) |
| `logintb` | Admin logins | `username`, `password` in plain text |

The old app kept no dates, no loans actually given, no repayments, and no phone numbers for members (`contact` is a
number the group assigned, not a phone).

## Decision

`php artisan import:legacy-chama {connection} {group} [--as-of=] [--dry-run]` imports into an existing group:

- **Members:** each `doctorapp` row with a name and a `contact` becomes an active member numbered `L-<contact>`, joined
  on the `--as-of` day. Its account has the email if it is a valid address no other account uses, and no phone: an
  official adds the phone before the member can sign in. Rows with no name or number are skipped and listed.
- **Payments:** each `payment` becomes an opening balance on the `--as-of` day: debit cash with the treasurer, credit the
  member's savings, with the old type in the description. Card and cheque payments go to cash too, since the chart has
  no bank account; the treasurer moves them when the group reconciles. A payment whose member wasn't imported, or of
  zero, is skipped and listed.
- **Not imported:** loan types (no rates or terms to build a loan product from; the command lists them for an official to
  set up), mentors (the platform has none, and their phones are lost), and `logintb` (never read: plain-text passwords
  have no place here, and every admin gets a new account).
- **Safe to repeat:** members are matched by their `L-` number and payments by the idempotency key
  `legacy:payment:<Payment_id>`, so a second run adds only what is new. The run is one transaction, checked for a zero
  trial balance before it commits; `--dry-run` rolls it back after printing the report.

## Consequences

- The group starts with each member's savings as the old app recorded them, on one day, without inventing dates or
  splitting payments into periods. Arrears start counting from the `--as-of` day.
- Old loans have to be entered by hand, as there is no record of who borrowed what.
- The `L-` numbers keep the old numbers recognisable next to members added later (`0001`, `0002`, …).
