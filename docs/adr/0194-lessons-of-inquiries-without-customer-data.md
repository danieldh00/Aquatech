# ADR 0194: Lessons of aanvragen, without customer data

**Status:** accepted · **Date:** 2026-12-31 · **Extends:** ADR 0191 (aanvragen in the Hub), ADR 0193 (conversations) · Melding: TAK-0627

## Context
Staff want to see that a question came up before and what was learned from it. Aanvragen are deleted twelve months after they were closed,
so what was learned must live somewhere else, and nobody would clean customer data out of it. Decided with the plan "one Hub" (Daniël
2026-12-31): without AI and without outside services.

## Decision
1. **A lesson is its own record** (`inquiry_lessons`): what it was about, one sentence, the part and subject of the first aanvraag, and a
   count. An aanvraag points to at most one lesson. Deleting the aanvraag leaves the lesson and its count.
2. **No customer data in a lesson.** The server refuses an e-mail address, a phone number, a postcode and the name of the customer of the
   aanvraag. The name is compared with its capital, because many names are normal words too ("tuin"). Staff can change and delete lessons.
3. **Finding is done by PostgreSQL.** `inquiries.words` is a generated column with the words as the Dutch dictionary shortens them.
   Alike means at least three shared words (two for a short message); a word that a fifth of all aanvragen has does not count, and a
   rare word counts most. Same customer goes first, then the same article code, then alike.
4. **Only on request.** The panel has its own address, so opening an aanvraag does not wait for the search.

## Alternatives
- AI that compares messages: costs money per aanvraag and sends customer text to a third party. Possible later, off by default.
- A search index (GIN): row level security keeps PostgreSQL from using it for this search, and twelve months of aanvragen is little.
- Tags that staff choose: one more thing to do and to keep tidy.

## Consequences
- A sentence can still describe somebody without a name. The screen says not to, and Geleerd shows everything in one list to check.
- Misspelled words are not found.
