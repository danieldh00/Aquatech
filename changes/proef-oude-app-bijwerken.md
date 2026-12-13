titel: Proefomgeving volgt nieuwe versies van de huidige app

## Nieuws
- Servertaak *Proefomgeving: oude app laten meebewegen met nieuwe versies*: daarna haalt de proefomgeving ook nieuwe versies van de huidige app (zoals de webshop) zelf op. [beheer]

## Changelog
- Servertaak 026 zet de servertaken van de proefomgeving op de vaste commit en werkt de proef bij; `0002-stack-bijwerken.sh` pint bij `DB_MODE=proef` ook de oude app (`OLD_APP_IMAGE`) op de digest van `:latest`, zodat een nieuwe release van de oude app de proef bijwerkt.
