## What and why

<!-- What changed, and why. Link the ROADMAP task or issue. -->

## How to test

<!-- Steps a reviewer can follow, plus screenshots for UI changes. -->

## Checklist

- [ ] Tests added or updated; `sail pest` passes
- [ ] `sail pint --test`, PHPStan, `npm run check` and `npm run types:check` pass
- [ ] Money stays in integer cents, and ledger postings go through `LedgerService::post()`
- [ ] Tenant-owned models use `BelongsToGroup`; cross-tenant access returns 404
- [ ] No secrets, and any new env variable is in `.env.example`
- [ ] Demo and test data are fictional
- [ ] `docs/ROADMAP.md` ticked, and an ADR added for any significant decision
- [ ] Commits are signed off (`git commit -s`)
