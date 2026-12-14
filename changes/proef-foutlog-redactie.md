---
titel: Foutlog van de proefomgeving beter afgeschermd
---

## Changelog
- Servertaak 0003 (proefomgeving verversen) maskeert in het foutlog nu ook `Basic`-inloggegevens, gequote waarden met spaties (`password = "a b c"`, ook enkele quotes) en wachtwoorden in adressen tot de laatste `@`.
- `readFailureLog` (platform/proefomgeving.js) opent het foutlog met `O_NONBLOCK`: een FIFO op die plek laat de server niet meer wachten en wordt geweigerd.
- Test dat elke geheime instelling (`type: 'secret'` in settings.js) uit de proefkopie gewist wordt, of bewust blijft (AI-sleutel, Graph-geheim).
