---
titel: Melding tijdens een update
---

## Nieuws
- Tijdens een update zie je bovenaan "Er wordt een update geïnstalleerd, even geduld…" in plaats van een foutmelding. Schermen laden daarna vanzelf opnieuw.

## Changelog
SPA API client: a 502/503/504, a connection failure or an HTML page instead of JSON is the update gap. GET requests retry with backoff (about two minutes) while `UpdateNotice` shows a banner; writes are never repeated and fail with a Dutch update message (input stays). `/up` is polled to hide the banner. Melding: update zichtbaar maken.
