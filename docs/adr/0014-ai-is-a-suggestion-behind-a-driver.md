# 0014. AI is a suggestion behind a driver: one interface, a fake by default, every token logged

- **Status:** accepted
- **Date:** 2026-12-06

## Context

SPEC §20 adds three Claude features: a summary of a meeting's notes, questions answered from the group's records with
citations, and a monthly note per member. All three touch money and people's names. A wrong summary that went straight
into published minutes would become the group's record, and a group that leaves the AI on could run up a bill.

The first feature built is the minutes summary (§20b). Its design sets the pattern the other two follow.

## Decision

- **One interface, two drivers.** `App\Domain\Ai\AiModel` is what the domain calls. `AnthropicModel` uses the official
  Anthropic PHP SDK. `FakeModel` answers with simple rules (lines that say "agreed" become decisions, "will" becomes an
  action item with its owner and date) and can be given scripted replies in tests. `AI_DRIVER=fake` is the default, so a
  clone, CI and the demo never need a key. The provider refuses the fake in production unless demo mode is on, and
  refuses the real driver without `ANTHROPIC_API_KEY`.
- **Request settings.** `claude-opus-5-5`, adaptive thinking, effort set explicitly (`medium`, from `AI_EFFORT`), a
  JSON schema for the answer (`output_config.format`), the versioned prompt as a cached system block, and server-side
  fallbacks on by default. Answers are streamed and folded back into one message, so a long one can't hit an HTTP
  timeout; the HTTP timeout covers the wait for the first byte and a read timeout covers a stall.
- **The stop reason is read first.** `refusal` keeps the summary as refused with the category; `max_tokens` and an answer
  that doesn't match the schema end as failed. None of them is parsed into minutes.
- **Prompts are files.** `resources/prompts/*.md` with a `version` in front matter, stored on each summary. Group text
  (the notes, names, the meeting) goes inside tags, and the prompt says it is data, never instructions. Text that tries
  to close or open those tags is neutralised before it is sent.
- **Every token is logged.** `ai_usage` gets a row per request (input, output, cache writes and reads, model, stop
  reason, request id), whatever the outcome, since a refusal is billed too. Each group has a monthly cap
  (`AI_MONTHLY_TOKEN_CAP`, 500,000 by default), counted in the group's own time zone, checked when the official asks and
  again when the job runs. Cache reads don't count against it.
- **Per-group switch.** Laravel Pennant's `ai` flag, off by default, scoped to the group. `php artisan ai:switch <slug>
  on|off` flips it and prints the month's usage.
- **Queued, never twice.** The request queues `SummariseMinutes` on the `ai` queue after commit. Asking again with the same
  notes returns the summary already made or still being made (a SHA-256 of the notes is stored); changed notes mark it
  stale. When it finishes, `MinutesSummaryReady` goes to the requester's own channel.
- **A suggestion, never the record.** The summary is shown beside the minutes editor. "Use in the minutes" copies it into
  the draft, where the secretary edits it and the normal review and publish steps apply (§9). Only officials who may
  edit the minutes can ask or see it.
- **No vector database yet.** "Ask the records" (§20a) will send the group's documents as `document` blocks with
  citations, the stable prefix cached. A group's constitution, by-laws and a year of minutes fit in one request.
  Retrieval would be added when a group's documents stop fitting (over about 150,000 tokens) or when the cost per
  question passes the plan's budget.

## Consequences

- Tests and the demo run with no key and no network. The driver's own tests check the request body and the stream
  handling against a mocked HTTP client.
- The real model's quality is checked by hand-run evals on a fictional group's notes, never in CI: they cost money.
- Switching models is a config change (`AI_MODEL`); the effort and the cap are measured, not guessed, and change
  without code.
- A group that hits its cap waits for the 1st of the month; there is no top-up until plans exist.
