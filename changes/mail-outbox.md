---
titel: Uitgaande mail gaat niet meer verloren bij een tijdelijke storing
---

## Nieuws
- Bestelbevestigingen, verzendmails, betalingsherinneringen en seizoensherinneringen worden bij een tijdelijke mailstoring bewaard en automatisch opnieuw geprobeerd. Lukt het uiteindelijk niet, dan krijgt de beheerder een melding in Bewaking.

## Changelog
- Structurele hiaat H-10. Migratie 110: tabel `mail_outbox` (bericht versleuteld, status wacht/verstuurd/mislukt, pogingen, volgende poging). Nieuw `platform/mail-outbox.js`: `mailer.send(bericht, { retry: true })` bewaart een bericht bij een tijdelijke fout (ETIMEDOUT, ECONNECTION, ESOCKET, EDNS, Graph throttling of -fout, SMTP 4xx; geen TLS-fout) en probeert het na 5 min, 30 min, 2 u en 6 u opnieuw (elke 5 minuten een ronde vanuit `main`). Een blijvende fout (geen mailserver, ongeldig adres, 5xx) gaat zoals altijd als fout naar de aanroeper. Een vol dagmaximum wordt ook bewaard: het bericht wacht 6 uur en telt dan niet als poging (hoogstens 3 dagen). Na de laatste poging staat het bericht op `mislukt` en meldt Bewaking (sleutel `mail-outbox`, sluit na een week zonder nieuw mislukt bericht). Het bericht wordt na verzenden of mislukken gewist; de regel blijft 14 dagen.
- Alleen aanroepen die `retry: true` meegeven worden bewaard: bestelbevestiging, verzendmail, betaalherinnering en andere klantmails van de webshop, factuurherinneringen en seizoensherinneringen. Schermen waar iemand het resultaat wil zien (testmail, offerte of factuur versturen) geven nog steeds direct een fout.
- Test: `test/mail-outbox.test.js`.
