# 0008. M-Pesa callbacks are stored first and find their group afterwards

- **Status:** accepted
- **Date:** 2026-12-03

## Context

Safaricom posts each M-Pesa Express result to the CallBackURL given with the prompt. The body names a
CheckoutRequestID, not a group. Every tenant model uses the `BelongsToGroup` scope, which fails closed with no
current group (ADR 0002). So the webhook can't read `mpesa_stk_requests` the normal way.

Safaricom also expects a fast answer. A slow or failed answer can mean a retry or a lost result, while the money has
already moved.

Options considered:
- **The group in the URL** (`/webhooks/mpesa/{secret}/stk/{group}`). This keeps the scope, but the URL then
  carries a tenant ID that Safaricom could echo into logs, and a callback can still contradict it.
- **A lookup table without a group**, mapping CheckoutRequestID to group. That adds a second copy of the mapping to
  keep in step, and a tenant-free table in a domain folder the arch test guards.
- **Store first, then one narrow scope bypass.**

## Decision

- The webhook checks the secret path segment (constant time, at least 32 characters) and an optional IP allowlist.
  It stores the raw body in `mpesa_callbacks` (encrypted, because it holds the payer's number), queues
  `ProcessStkCallback` on the `payments` queue, and answers `{"ResultCode": 0}`.
- `mpesa_callbacks` is platform data (`App\Models\MpesaCallback`), not a tenant model: until it is read, it belongs to
  no group. Processed rows are pruned after 90 days.
- `StkRequestLocator` is the one place in payments that looks past the group scope. It reads only `group_id` for the
  CheckoutRequestID. Everything after that runs inside `CurrentGroup::run()` with the scope back on.
- Settling locks the request row. Paid is final, and the contribution's idempotency key is the CheckoutRequestID; the
  receipt is unique too. So repeated callbacks, or a callback racing the status query, count the money once.

## Consequences

- A callback is never lost to a slow database or a worker restart. It waits in the table, and a failed job can be
  retried from Horizon.
- The bypass is listed in `BelongsToGroup`'s docblock with the others, and it is small enough to review on sight.
- Callbacks for prompts this platform didn't send are kept and marked `unknown_request`. Reconciliation can report
  them later.
