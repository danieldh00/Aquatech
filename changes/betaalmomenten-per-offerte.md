---
titel: Betaalmomenten per offerte
bump: minor
---

## Nieuws
- [offertes.inzien] Offerte: het blok "Betaling in termijnen" heet nu "Betaalmomenten". Kies een schema of maak een eigen verdeling, bijvoorbeeld 40% bij akkoord, 25% bij de start en 35% na oplevering. De klant ziet het schema niet.
- [offertes.inzien, facturen.inzien] Bij akkoord gaat het eerste betaalverzoek vanzelf naar de klant. Latere termijnen staan als conceptfactuur klaar om te controleren en te versturen. De eindfactuur trekt af wat al is gefactureerd.
- [offertes.inzien] Per termijn stel je in: automatisch mailen, een seintje aan ons vooraf en een herinnering aan de klant. Offerte, bestelling en werkorder tonen de stand per termijn.
- [beheer] Beheer > Modules > Offertes: betaalschema's: eigen schema's, eigen betaalmomenten en het standaardschema voor Handel en Installatie. Er staat nog geen standaard aan.
- [beheer] Beheer > Mail-opmaak > Mailteksten: teksten voor het betaalverzoek en de herinnering per termijn.
- [facturen.inzien] Betalingsherinneringen gaan nu op de ingestelde dag weg; dat was een dag later.
- [offertes.bewerken] Het bolletje bij "Soort offerte" blijft niet meer op de oude soort staan.

## Changelog
- Payment plans per quote (`quote_instalments`, migration 0667, setting `paymentSchedules`, hourly `offertes-betaalmomenten`), every instalment as a deposit invoice and the last one as the final invoice (ADR 0176, TAK-0402).
- Mail templates `instalment_request` and `instalment_reminder` per kind; payment reminders compare plain dates.
- Payee name on a transfer and QR code follows the company block of the kind; notice on the payment reminders card.
- The kind switch of a quote changes after the click event, so the browser no longer puts the old dot back.
