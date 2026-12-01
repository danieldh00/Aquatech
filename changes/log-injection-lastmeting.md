---
titel: Codescan-melding in de lastmeting opgelost
---

## Changelog
- `tools/load-measure.js`: de schaal wordt vooraf tegen de vaste lijst `SCALES` gecontroleerd en alleen die vaste naam komt in het log; het pad van `--out` wordt niet meer gelogd. Lost de CodeQL-melding *Log injection* (invoer van de opdrachtregel in de console-uitvoer) op. Alleen een ontwikkelhulpmiddel, geen effect op de app.
