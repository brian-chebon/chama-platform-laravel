# 0016. Monthly notes go through the Message Batches API, written from figures the app works out

- **Status:** accepted
- **Date:** 2026-12-06

## Context

SPEC §20c gives every member a short note on their month: what they saved, what they owe, whether they are behind,
and what comes next. Unlike the other two AI features, nobody is waiting for it: it goes out once a month, to every
member of every group with AI on, so the request count is the number of members, not the number of questions.

A note about someone's money must not be wrong. A model asked to read a ledger and total it can add up wrongly, and
the member would have no way to tell.

## Decision

- **The app works out the figures; the AI only words them.** `MemberMonthFacts` builds one English line per figure
  from the books: each member account at the start and end of the month with what went in and out (from the member
  statement), where the member stands on each active contribution schedule (the arrears calculation the reminders
  use), and the next or overdue loan instalment. Amounts are formatted by `Money`. The prompt says to copy them as
  written and never compute a new one. The lines are stored on the note and shown under it, so the member can check the
  words against the figures, and the page says the figures win.
- **One Message Batch a month.** `ai:monthly-notes` runs on the 1st at 07:00 Nairobi time. For each group with AI on
  and allowance left, it keeps a queued note per active member, then sends every note not yet sent in batches of up to
  1,000 requests, one request per member, with the same request settings as the other features (model, adaptive
  thinking, explicit effort, the cached versioned prompt, fallbacks). A batch costs half as much, and nobody needs the
  answer within seconds.
- **Matched by id, never by order.** Each request's `custom_id` is the note's id. `ai:collect-batches` runs every ten
  minutes; once a batch has ended it reads every result, finds the note by `custom_id`, logs the tokens against the
  note's group and member, keeps the note, and tells the member. A request that errored or expired wasn't billed and
  ends as failed; a note the batch returned nothing for ends as failed too.
- **Rerunnable.** Notes are unique per member and month. Run again for the same month, the command skips the notes
  already made and sends any a failed send left waiting. A failed month can be retried with `--month`.
- **Batches belong to no group.** One batch carries every group's notes; the `ai_batches` row has no tenant, and each
  note carries its group. Results are processed inside each note's group.
- **Same interface pattern as ADR 0014.** `AiBatches` is a second interface on both drivers. The fake answers at once
  with the figures after a greeting and keeps its results in the cache, as plain values, for the collecting process
  to read.

## Consequences

- The notes are made on the 1st, so they count against the new month's allowance. A note is about 1,500 tokens, so a
  group of 50 members spends about 75,000 of the default 500,000. The cap is checked when the notes are made, not per
  request, so a group near its cap can go over it by one month's notes; the usage is still logged against it.
- Notes take minutes to an hour to arrive, and at most 24 hours (when a batch expires). Members are told when theirs
  is ready.
- The note names the member by first name and carries amounts; the member's phone number, ID number and other
  members' figures never go to the AI.
