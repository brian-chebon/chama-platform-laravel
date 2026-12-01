# 0005. Front-end checks with Vite+ (Oxlint, Oxfmt, Vitest) instead of ESLint and Prettier

- **Status:** accepted
- **Date:** 2026-12-01

## Context

The plan (CLAUDE.md, ROADMAP Phase 0) named ESLint, Prettier, `tsc` and Vitest for the front end. The official Laravel
React starter kit, which this app is built on, now ships **Vite+** (`vite-plus`) instead. Vite+ bundles:

- **Oxlint:** a linter that implements ESLint's core rules and the popular plugins (typescript-eslint, React, React
  Hooks, jsx-a11y), with type-aware rules;
- **Oxfmt:** a Prettier-compatible formatter;
- **Vitest:** the test runner.

The kit's config already sets them up (`lint` and `fmt` blocks in `vite.config.ts`), and `vp check` runs format, lint
and type checks together.

## Decision

Keep the kit's Vite+ toolchain. Don't add ESLint or Prettier.

- npm scripts: `lint` (`vp lint`), `format` / `format:check` (`vp fmt`), `types` (`tsc --noEmit`), `test`
  (`vp test run`). The kit's `check`, `check:fix` and `types:check` scripts stay.
- Vitest config lives in the `test` block of `vite.config.ts`, as the Vite+ docs recommend. Tests sit next to the code
  as `*.test.ts(x)`, use jsdom and Testing Library, and import from `vite-plus/test`.

## Consequences

- No second linter or formatter fighting over the same files, and no extra dependencies to keep in sync.
- Starter-kit upgrades keep working, because the config is the kit's own.
- Job posts say "ESLint" and "Prettier". The README says "Oxlint (ESLint-compatible rules) and Oxfmt
  (Prettier-compatible)", which is accurate and recognisable.
- An ESLint plugin with no Oxlint equivalent would need an exception. Revisit if one becomes necessary.
