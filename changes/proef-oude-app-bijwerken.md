---
titel: Proefomgeving volgt nieuwe versies van de huidige app
---

## Nieuws
- [beheer] Nieuwe servertaak voor de proefomgeving: daarna haalt de proef ook nieuwe versies van de huidige app (zoals de webshop) zelf op.

## Changelog
- Servertaak 026 zet de servertaken van de proefomgeving op de vaste commit en werkt de proef bij; `0002-stack-bijwerken.sh` pint bij `DB_MODE=proef` ook de oude app (`OLD_APP_IMAGE`) op de digest van `:latest`, zodat een nieuwe release van de oude app de proef bijwerkt.
