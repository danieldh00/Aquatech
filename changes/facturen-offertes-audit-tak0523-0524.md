---
titel: Facturen, retouren en offertes betrouwbaarder
---

## Nieuws
- [facturen.inzien] Het openstaande bedrag is nu overal hetzelfde: wat er na creditfacturen echt nog open staat, in de lijst, bij debiteuren, in de KPI's, in de mail en in de QR-code.
- [facturen.bewerken] Heeft een collega een conceptfactuur intussen gewijzigd, dan krijg je een melding in plaats van dat zijn werk wordt overschreven. Bij Definitief maken vraagt AquaTech wat er moet gebeuren met een oudere factuurdatum.
- [verkooporders.inzien] Een retour op een offerte met korting wordt gecrediteerd voor wat de klant echt betaalde.
- [offertes.inzien] Een offerte verlaten kost geen werk meer: AquaTech slaat eerst op en vraagt alleen iets als opslaan niet kan. Bij een andere klant vraagt AquaTech of de artikelprijzen opnieuw berekend moeten worden.
- [offertes.inzien] Is een offerte gewijzigd terwijl de klant hem leest, dan ziet de klant direct de nieuwe versie.

## Changelog
Melding: TAK-0523 en TAK-0524 (auditbevindingen).
- Facturen: één definitie van het openstaande bedrag (`OpenAmount`), `version` op concepten (409 `changed_elsewhere`), vraag bij een oudere factuurdatum, telefoonnummer blijft bewaard, prijscorrectie boekt geen voorraad, aanbetaling nooit te veel gecrediteerd.
- Retouren: creditnota en voorgestelde terugbetaling met het aandeel in de offertekorting, over meerdere deelretouren samen nooit te veel.
- Rapportage: leest in blokken in plaats van alles in het geheugen; verborgen bedragen vallen uit de grafiek.
- Visma: van sandbox naar productie vergeet de nummers van de sandbox; terug naar sandbox kan niet meer zodra er iets in de echte administratie staat, zodat facturen nooit dubbel gaan.
- Offertes: eerst opslaan bij verlaten, `draft_version` op opslaan, antwoorden van een andere offerte worden genegeerd, prijsvraag bij een andere klant, kopie zonder oude termijndatum, opties uit een sjabloon staan uit, reiskosten als eigen regel als er alleen opties zijn, verzendkosten blijven volgen.
- Openbare offerte: nieuwe versie op dezelfde pagina, duidelijke tekst zonder geldige link.
- Openbare offerte op de telefoon: kolom Totaal blijft zichtbaar bij een regelkorting. Toetsenbordfocus blijft in een vraagvenster dat net opent.
- Filter Handel/Installatie op facturen gebruikt weer de index onder row-level security.
