# 0006. Roles as a column on memberships, not spatie/laravel-permission

- **Status:** accepted
- **Date:** 2026-12-01

## Context

SPEC §12 planned spatie/laravel-permission in teams mode (team = group) for roles. In practice the roles are fixed by
the product (SPEC §1): member, treasurer, secretary and chairperson. A person has exactly one role in a given group,
and can hold different roles in different groups. What each role may do is decided in code (policies and the
maker-checker rule), not configured by groups.

## Decision

- A membership carries its role in a `role` column, cast to the `MembershipRole` enum. Treasurer, secretary and
  chairperson are officials.
- Authorisation is Laravel policies (one per model) that check the current membership's role, plus the maker-checker
  rule for approvals (CLAUDE.md rule 5).
- Sanctum token abilities come from the role (`MembershipRole::abilities()`): `read` and `pay` for everyone, plus
  `treasurer`, `secretary` or `chair`.
- No spatie/laravel-permission. SPEC §12 and CLAUDE.md are updated to match.

## Consequences

- No extra package or tables, and no team-context switching on every request: the role is already on the membership
  that the `group` middleware loads.
- Roles are tenant-scoped for free, because memberships are.
- Changing a role is an ordinary update to a membership, and it is audited with the officials' other actions.
- Groups can't define custom roles or fine-grained permissions. Revisit, with a new ADR, if a SACCO needs that (for
  example a "loans officer" who can approve loans but not payouts).
