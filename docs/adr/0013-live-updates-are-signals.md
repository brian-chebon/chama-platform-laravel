# 0013. Live updates are signals: ids and counts on the wire, details from the API

- **Status:** accepted
- **Date:** 2026-12-06

## Context

SPEC §15 asks for live updates: the pay screen should hear when M-Pesa confirms, everyone at a meeting should see the
marks and the cash add up, and officials should see new requests without reloading. Laravel Reverb gives private
channels over WebSockets; the web listens with Echo and the Flutter app speaks the Pusher protocol.

Two questions decide how safe and how simple that is:

1. **What goes in an event?** The group channel is joined by every active member. Putting data in its events (who
   paid, the attendance list) would bypass the policies that decide who may see what: a member may see the totals of a
   meeting, not each other's loans.
2. **How do clients find the server?** Echo's usual setup bakes `VITE_REVERB_*` into the JavaScript at build time,
   but the production images are built once in CI and deployed to any host (ADR 0007).

## Decision

- **Events are signals.** `PaymentConfirmed` and `PaymentFailed` go on the private channels of the member who paid and
  whoever sent the prompt, with the payment's id, status and amount: theirs to see. On `group.{id}`, `MeetingUpdated`
  carries the meeting's id, status and attendance counts, and `ContributionRecorded` carries the contribution's id, its
  schedule and its date, never the member or the amount. Clients reload the page's props or call the API, where the
  policies apply. Inbox messages go on the person's own channel through Laravel's broadcast notifications.
- **After commit, queued, quiet when seeding.** Every event implements `ShouldDispatchAfterCommit` (a rolled-back
  payment never shows as paid), is queued with the notifications, and goes through `Notifier::live()`, which seeding
  and imports mute.
- **Settings at run time.** The public key, host, port and scheme are shared with pages as an Inertia prop and with the
  app by `GET /api/v1/realtime`. The secret never leaves the server. The CSP's `connect-src` names the socket's origin.
- **The app signs joins with its token** at `POST /api/v1/broadcasting/auth`; the web uses `/broadcasting/auth` with
  its session. Both run the same channel checks (`app/Domain/Realtime/Channels`).
- **Polling stays.** Live updates make screens faster; they are never the only way to learn something. The pay screen
  still polls, and every page is right on its next load.

## Consequences

- A live update costs one extra request per listening client (the reload). For a chama of 20 to 200 people that is
  nothing, and it keeps one source of truth for what each person may see.
- Turning live updates off (`BROADCAST_CONNECTION=log`) changes no behaviour, only speed: tests and the demo can run
  without a Reverb process.
- Production runs a `reverb` container behind nginx's `/app/` location with the WebSocket upgrade; its HTTP API
  (`/apps/`) is reachable only inside the Docker network.
