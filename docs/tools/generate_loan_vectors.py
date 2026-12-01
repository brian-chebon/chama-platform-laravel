#!/usr/bin/env python3
"""Generate docs/loan-test-vectors.json: the loan schedules every implementation must reproduce (SPEC §7).

This is a separate implementation on purpose. It uses exact fractions, so the expected rows don't come from the PHP code
they test. Run it from the repo root with `python3 docs/tools/generate_loan_vectors.py` after changing the cases.

Rules, with r = rate_bp / 10000 per month and HALF_UP rounding to whole cents:
- flat: total interest I = round(P * r * n). Each installment takes floor(P / n) principal and floor(I / n) interest;
  the last one takes what remains of each.
- reducing (annuity): payment A = round(P * r / (1 - (1 + r)^-n)), computed exactly as
  P * b * (10000 + b)^n / (10000 * ((10000 + b)^n - 10000^n)) with b = rate_bp. Each period, interest = round(balance * r)
  and principal = A - interest; the last period's principal is whatever balance remains. With r = 0 the principal is
  split like the flat method.
"""

import json
from fractions import Fraction
from pathlib import Path


def half_up(value: Fraction) -> int:
    """Round a non-negative fraction to the nearest integer, halves away from zero."""
    if value < 0:
        raise ValueError("amounts in a schedule are never negative")
    return int((value * 2 + 1) // 2)


def even_split(total: int, n: int) -> list[int]:
    share = total // n
    return [share] * (n - 1) + [total - share * (n - 1)]


def flat(p: int, bp: int, n: int) -> dict:
    interest = half_up(Fraction(p * bp * n, 10000))
    rows, balance = [], p
    for i, (pr, it) in enumerate(zip(even_split(p, n), even_split(interest, n)), start=1):
        balance -= pr
        rows.append({"n": i, "principal_minor": pr, "interest_minor": it, "payment_minor": pr + it, "balance_minor": balance})
    return {"installment_minor": None, "rows": rows}


def reducing(p: int, bp: int, n: int) -> dict:
    if bp == 0:
        rows, balance = [], p
        for i, pr in enumerate(even_split(p, n), start=1):
            balance -= pr
            rows.append({"n": i, "principal_minor": pr, "interest_minor": 0, "payment_minor": pr, "balance_minor": balance})
        return {"installment_minor": None, "rows": rows}

    growth = (10000 + bp) ** n
    payment = half_up(Fraction(p * bp * growth, 10000 * (growth - 10000 ** n)))

    rows, balance = [], p
    for i in range(1, n + 1):
        interest = half_up(Fraction(balance * bp, 10000))
        principal = balance if i == n else payment - interest
        balance -= principal
        rows.append({
            "n": i,
            "principal_minor": principal,
            "interest_minor": interest,
            "payment_minor": principal + interest,
            "balance_minor": balance,
        })
    return {"installment_minor": payment, "rows": rows}


CASES = [
    ("flat-basic", "flat", 5_000_000, 1000, 3, "KES 50,000 at 10% a month flat over 3 months"),
    ("flat-remainders", "flat", 1_000_001, 333, 7, "Uneven split: the last installment absorbs both remainders"),
    ("flat-one-month", "flat", 250_000, 500, 1, "Single installment"),
    ("flat-zero-rate", "flat", 100_000, 0, 4, "Interest-free"),
    ("flat-half-up", "flat", 101, 5000, 1, "Total interest of 50.5 cents rounds up to 51"),
    ("flat-long", "flat", 30_000_000, 150, 24, "KES 300,000 at 1.5% a month over 2 years"),
    ("reducing-basic", "reducing", 10_000_000, 150, 12, "KES 100,000 at 1.5% a month over a year"),
    ("reducing-high-rate", "reducing", 5_000_000, 1000, 3, "KES 50,000 at 10% a month over 3 months"),
    ("reducing-zero-rate", "reducing", 1_000_000, 0, 3, "Interest-free: principal split evenly"),
    ("reducing-one-month", "reducing", 100_000, 200, 1, "One period: principal plus one month of interest"),
    ("reducing-odd", "reducing", 123_457, 299, 5, "Odd amounts that exercise rounding every period"),
    ("reducing-long", "reducing", 50_000_000, 125, 36, "KES 500,000 at 1.25% a month over 3 years"),
    ("reducing-small", "reducing", 999, 1200, 6, "A tiny loan where interest rounds to a few cents"),
]


def main() -> None:
    cases = []
    for case_id, method, p, bp, n, note in CASES:
        result = flat(p, bp, n) if method == "flat" else reducing(p, bp, n)
        rows = result["rows"]
        assert sum(r["principal_minor"] for r in rows) == p and rows[-1]["balance_minor"] == 0
        assert all(min(r["principal_minor"], r["interest_minor"]) >= 0 for r in rows)
        cases.append({
            "id": case_id,
            "note": note,
            "method": method,
            "principal_minor": p,
            "rate_bp": bp,
            "term_months": n,
            "expected": {
                "installment_minor": result["installment_minor"],
                "total_interest_minor": sum(r["interest_minor"] for r in rows),
                "total_payable_minor": sum(r["payment_minor"] for r in rows),
                "rows": rows,
            },
        })

    document = {
        "version": 1,
        "description": "Loan schedules every implementation must reproduce exactly (SPEC §7). Generated by "
        "docs/tools/generate_loan_vectors.py; copied into the WordPress plugin and the Flutter app.",
        "rules": {
            "units": "Integer cents (KES). rate_bp is basis points per month: 1000 = 10.00%.",
            "rounding": "HALF_UP to whole cents.",
            "flat": "I = round(P*r*n); installment principal floor(P/n) and interest floor(I/n); the last takes the rest.",
            "reducing": "A = round(P*r/(1-(1+r)^-n)) computed exactly; interest = round(balance*r); principal = A - interest; "
            "the last principal is the remaining balance. r = 0 splits the principal evenly.",
        },
        "cases": cases,
    }

    out = Path(__file__).resolve().parents[1] / "loan-test-vectors.json"
    out.write_text(json.dumps(document, indent=2) + "\n")
    print(f"Wrote {len(cases)} cases to {out}")


if __name__ == "__main__":
    main()
