---
titel: Facturen op tijd betaald en klaar voor livegang
---

## Nieuws
- [facturen.inzien] Een klant krijgt alleen nog een herinnering voor een factuur die hij echt heeft. Bij Facturen kies je de status "Nog niet verstuurd" om te zien welke nog weg moeten. Ze staan ook op het overzicht bij Openstaande taken.
- [facturen.bewerken] Geef je een factuur op papier mee, vink dat dan aan op de factuur. Met "Geen herinnering tot" pauzeer je de herinneringen van één factuur.
- [facturen.bewerken] Vink meerdere facturen aan en zet ze met "Betaald op …" in één keer op betaald.
- Kwam een mail over een offerte, factuur, bestelling, inkooporder of afspraak niet aan, dan staat hij op het overzicht bij Openstaande taken. Met "Opnieuw versturen" probeer je het nog een keer.
- [webshop.inzien] Een verkooporder die vooraf per bank betaald wordt, krijgt na zeven dagen één herinnering met de betaalgegevens.
- [beheer] Na het terugzetten van een back-up zie je welke gegevens daarna nog zijn gemaakt en dus opnieuw moeten. De lijst is ook als Excel te downloaden.
- [beheer] Back-ups toont de vingerafdrukken van de sleutels voor herstel, zodat je ze met de wachtwoordkluis kunt vergelijken.
- [beheer] Bewaking let op de grootte van de database en waarschuwt als de bestanden op de server ouder zijn dan de app. Updates laat zien hoe lang de app bij de laatste update weg was.
- [klanten.inzien] Klant wissen verwijdert nu ook eigen prijsafspraken, de gebruikersnaam, de notitie bij een terugbetaling en de bezorgtijden van een transport.

## Changelog
Melding: TAK-0540, TAK-0539 en TAK-0547.
- Facturen: `Invoice::undelivered()` bepaalt welke facturen de klant nog niet heeft (filter `status=niet_verstuurd`); `handed_over_at` en `no_reminder_until` via `PUT /api/invoices/{id}/follow-up` (migratie 0675). Mislukte mails als open taak met `POST /api/tasks/mail/{kind}/{id}`. Betaalherinnering voor verkooporders die vooraf betaald worden (mailtekst `reminder_prepaid`).
- Livegang en herstel: servertaak 0025 (`aquatech-servertaken controle`) en `bijwerken` op de VPS; `back-ups:sleutelproef` en 0022 `--app-sleutel-zetten` bewijzen de app-sleutel; `RestoreLoss` vergelijkt na een terugzetting; 0002 stopt eerst alleen `queue` en `scheduler` en meet de stilstand; controles `database-grootte` en `serverbestanden`.
- Tests: rechten op zoeken, AI-tools en pushberichten; elke tekstkolom rond een klant na het wissen; lijsten achter vaste regels; twee met de hand uitgerekende tuinen; `FakePayments`; `stubFetch(...).sent()` controleert wat een scherm verstuurt.
- AVG: `PriceAgreementPersonData` (blad Prijsafspraken in de export); `users.username`, notities bij terugbetalingen en vervoerdersteksten worden gewist.
- Beveiligingsupdate van `egulias/email-validator` naar 4.0.7 (twee adviezen van 2026-12-28).
