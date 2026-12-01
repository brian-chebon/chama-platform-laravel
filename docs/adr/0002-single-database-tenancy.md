# 0002. Single-database tenancy with a group scope that fails closed

- **Status:** accepted
- **Date:** 2026-12-01

## Context

Every chama, welfare group or SACCO is a tenant. Groups are small (tens to a few hundred members), there will be many of
them, one person can belong to several, and the whole platform runs on one small VM with one MySQL database (SPEC §23).
The worst bug this product can have is one group seeing another group's money.

Options considered:

1. **A database per group:** strongest isolation, but migrations, backups and connections multiply with every group,
   and cross-group features (a person's group switcher, the super-admin back office) need cross-database queries.
2. **A PostgreSQL schema per group:** MySQL, the primary database, has no equivalent.
3. **One database, a `group_id` column on every tenant table:** simple to run, but isolation depends on every query
   being filtered.

## Decision

Option 3, with the filtering made automatic and failure-safe:

- Every tenant table has `group_id` and an index that leads with it (SPEC §3). Keys are ULIDs.
- Every tenant model uses the `BelongsToGroup` trait: a global `GroupScope` adds `where group_id = current`, `group_id`
  is filled on create, and saving a row for another group, or moving a row between groups, throws.
- The current group lives in `CurrentGroup`, a scoped container binding (reset between requests and queued jobs). The
  `group` route middleware sets it from the `{group}` parameter, and jobs, commands and tests use `CurrentGroup::run()`.
- **Fail closed:** querying a tenant model with no current group throws `MissingCurrentGroup`; there is no
  "all groups" fallback.
- Someone who isn't an active member of the group gets **404, not 403**, so a URL never confirms that a group exists.
- Ledger lines point at a `membership`, not at a user, so a person's money in one group never mixes with another.
- **The only bypasses** (`withoutGlobalScope(GroupScope::class)`) are the super-admin back office and
  `User::memberships()`, which lists a person's groups for the group switcher. Any new bypass needs an ADR.
- A Pest arch test checks that every model under `app/Domain` (except `Group`) uses `BelongsToGroup`, and feature tests
  cover cross-tenant reads and writes.

## Consequences

- One schema, one migration run and one backup for all groups. Cross-group admin reports are plain queries.
- A forgotten filter can't leak data silently: either the scope applies or the code throws.
- Anything that loads tenant rows must set the current group first, including queued jobs and scheduled commands.
- Route-model binding normally runs before route middleware, so the `group` middleware is given priority over
  `SubstituteBindings`: `/groups/{group}/members/{member}` then binds `{member}` inside the group, and another group's
  record is a 404.
- For the same reason, every tenant route sits under `/groups/{group}/...`, the API included (the SPEC §13 routes
  such as `loans/{loan}` move under it). The app always knows its current group, and no unscoped lookup by id is
  needed.
- A single noisy group can slow others down. Revisit (option 1 for some tenants) if a SACCO needs its own data
  residency or a contractual isolation guarantee.
