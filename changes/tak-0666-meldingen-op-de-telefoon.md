---
titel: Meldingen komen aan op de telefoon
---

## Nieuws
- [mobiel.app] Meldingen van de mobiele app komen nu aan op iPhone en Android. De proefmelding gaat direct weg en het scherm zegt wat er misgaat als hij niet verstuurd kan worden.

## Changelog
The push services of Apple, Google and Mozilla are allowed in the outgoing filter (`egress.conf`, aliases in `compose.yaml`), with server task 051 (apps01) and 017 (VPS). `POST /api/push/test` sends during the request and answers with `problems` (Melding: TAK-0666).
