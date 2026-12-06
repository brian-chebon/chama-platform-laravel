# 0015. Ask the records sends every record, with citations, and adds retrieval only when they stop fitting

- **Status:** accepted
- **Date:** 2026-12-06

## Context

SPEC §20a lets any member ask a question of the group's records: the constitution, by-laws and other documents, and
the minutes and resolutions of the last year. The answer must quote the records, so a member can check it instead of
trusting it, and it must not make up a rule the group never adopted.

The usual design is retrieval: split the records into chunks, embed them, store the vectors, and send the few chunks
nearest the question. That needs an embedding model, a vector store, a chunking policy, and an index to keep in step
with every new document version and published minutes. A chama's records are small: a constitution is a few pages,
and twelve months of minutes are a few dozen pages.

## Decision

- **No retrieval.** Every current, readable document and every published minutes of the last 12 months goes with each
  question, as plain-text `document` blocks with `citations: {enabled: true}` (`App\Domain\Ai\RecordSources`).
- **A fixed order, cached.** Documents first (the constitution, then the by-laws, then the rest by title), then minutes
  from oldest to newest, with the cache breakpoint on the last record. Every question in the group reuses that prefix
  until a document or minutes change, so later questions pay a fraction of the input.
- **A budget, not a context window.** The records are capped at 400,000 characters (about 100,000 tokens), for a
  predictable cost per question. Past that, the oldest minutes are left out first. Each question stores how many
  records were sent (`sources`) and how many didn't fit (`sources_left_out`), and the page says when some were left
  out.
- **Quotes, not structured output.** Citations can't be combined with a JSON schema, so the answer is text and the quotes
  come from the citation blocks: each `char_location` citation is matched to the record by `document_index` and copied
  into the question with that record's id and title, so it still reads after a new version replaces the document.
- **Same guardrails as the summary (ADR 0014).** A queued job on the `ai` queue, the stop reason read first, every
  request logged in `ai_usage` against the group's monthly cap, the prompt versioned in `resources/prompts`, the question
  in tags it can't close, the records treated as data. Answers go only to the person who asked, on their own channel
  (`AiAnswerReady`); officials don't see members' questions.

## When to add retrieval

Add it when `sources_left_out` is above zero for more than one question in ten across groups, or when a group's
records pass about 300 pages. Until then retrieval adds cost and moving parts, and it can miss the clause that answers
the question; sending everything cannot.

## Consequences

- Each question costs roughly the size of the group's records in input tokens, mostly as cache reads after the first.
  The monthly cap bounds it.
- The fake driver quotes the sentence that shares the most words with the question, so the demo and the tests show real
  citations without a key.
- Scanned PDFs have no text and are never sent; the documents page already tells officials to upload a typed version.
