---
name: servertaak
description: NIEUWE stack (ops/). Leg serverwerk vast als versiebeheerde servertaak in ops/servertaken/ met afvinklijst, in plaats van losse commando's. Voor de bestaande hub-server gebruik je /servertaak-toevoegen.
---

# Servertaak (nieuwe stack)

Alleen voor de nieuwe stack (`ops/`). Serverwerk voor de bestaande app (`deploy/`, `HOST_TASKS`) gaat via
`/servertaak-toevoegen`.

Claude voert nooit zelf commando's uit op een server (vangrail `server-commands`). Serverwerk wordt een
servertaak die de eigenaar op de server draait vanaf een vaste commit-SHA.

1. Maak `ops/servertaken/NNNN-<omschrijving>.sh` (volgend vrij nummer).
2. Opbouw van het script:
   - `#!/usr/bin/env bash` en `set -euo pipefail`
   - een kopblok met doel, vereisten, verwachte duur en hoe je het terugdraait
   - idempotent: twee keer draaien mag geen schade doen
   - controleert vooraf zijn aannames (juiste map, compose-project, vrije schijfruimte) en stopt anders
   - logt elke stap leesbaar
3. **Geen hostnamen, IP-adressen, gebruikersnamen of geheimen** in het script: de repo is openbaar.
   Lees ze uit de serveromgeving (een bestand onder `/etc/` of omgevingsvariabelen) en documenteer welke.
4. Een nieuwe service in een gedeeld Docker-netwerk krijgt nooit de naam van een bestaande service
   (elke servicenaam is daar ook een netwerkalias).
5. Voeg de taak toe aan de afvinklijst in `ops/servertaken/README.md` met: nummer, doel, commit-SHA om te
   draaien, en de controle achteraf.
6. Geef in de PR de exacte aanroep, bijvoorbeeld:
   `git -C /opt/<project> fetch && git -C /opt/<project> checkout <sha> && ops/servertaken/NNNN-....sh`
   Nooit een los commando in de chat.
