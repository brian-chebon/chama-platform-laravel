# 0001. Record architecture decisions

- **Status:** accepted
- **Date:** 2026-12-01

## Context

This platform handles other people's money records, and its design choices (tenancy, money representation, ledger
rules) are hard to change later. Reviewers and future contributors need to see why the code looks the way it does, not
just what it does.

## Decision

Significant decisions are recorded as short Architecture Decision Records in `docs/adr/NNNN-title.md`, numbered in
order, with Status, Context, Decision and Consequences sections (the format is in `docs/adr/README.md`).

- A decision is "significant" when reversing it would touch many files, change stored data, or change a promise made to
  users (security, money, privacy).
- ADRs are never edited to change their meaning. A changed decision gets a new ADR, and the old one is marked
  "superseded by NNNN".
- An ADR is written in the same branch as the code that implements it.

## Consequences

- Interview and review questions ("why not one database per group?") have a written answer next to the code.
- Small overhead per decision. Routine choices (naming, file layout) stay out of ADRs.
