# 0003. Money as integer cents

- **Status:** accepted
- **Date:** 2026-12-01

## Context

Every number in this product that matters is an amount of Kenyan shillings: contributions, fines, loan schedules,
M-Pesa receipts. Binary floating point can't represent 0.10 exactly, so float sums drift, and a ledger that is off by a
cent is wrong. Loan interest and percentage fines produce fractions of a cent that must be rounded the same way in
Laravel, in the Flutter app and in the WordPress calculator (SPEC §7).

## Decision

- Amounts are stored as **integer minor units (cents) in `bigint` columns**, named `*_minor`. The currency is KES; there
  is no currency column.
- In PHP, amounts are a `Money` value object (`App\Domain\Shared\Money`): immutable, holding an `int` of cents, with
  arithmetic, formatting (`KES 1,234.50`) and parsing that rejects more than two decimal places instead of rounding.
- Maths that can produce fractions of a cent (rates, multipliers, schedules) runs on `BigDecimal` (brick/math) at a
  scale of at least 10, and rounds to cents once, with **HALF_UP** (SPEC §5).
- Rates are **basis points per month** (1000 bp = 10.00%), stored as integers.
- Splitting an amount gives every part the floor of an even share, and the last part absorbs the remainder, so parts
  always add back up to the whole.
- The API sends amounts as `{minor, currency, formatted}`. Clients do arithmetic on `minor` and show `formatted`.
- No floats anywhere: an arch test bans `round`, `floor`, `ceil` and `floatval` in the ledger code.

## Consequences

- Sums and balances are exact, in PHP and in SQL `SUM()`.
- 64-bit integers hold about 92 trillion shillings, so overflow is not a practical risk. `Money` throws rather than
  wrapping if it ever happens.
- Every boundary (forms, CSV imports, M-Pesa payloads, which send shillings as decimals) has to convert explicitly with
  `Money::parse()`. That's more code, and it is deliberate.
- Supporting another currency would need a currency column and `Money` carrying its currency. That's out of scope.
