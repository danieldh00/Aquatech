---
titel: Uitlopende artikelen
bump: minor
---

## Nieuws
- [artikelen.inzien] Nieuw vinkje "Uitlopend" op een artikel of subartikel, ook via "Bulk bewerken". Zo'n artikel wordt niet meer bijbesteld en is te koop zolang de voorraad strekt. Is alles verkocht en geleverd, dan gaat het vanzelf naar het archief. Komt er weer voorraad, dan komt het artikel terug.
- [verkooporders.inzien] Van een uitlopend artikel kun je niet meer bestellen of offreren dan er vrij op voorraad is.
- In de webshop staat "Uitlopend" achter de voorraad van zo'n artikel.

## Changelog
- Uitlopende artikelen (`articles.phase_out`, `phase_out_archived`, migratie 0682): uitgesloten van bestelvoorstel, automatische inkooporders en levering door de leverancier; grens op de vrije voorraad bij webshop, handmatige bestelling, orderwijziging en offerte (`PhaseOutLimit`); automatisch archiveren en terughalen na elke boeking of reservering en elk kwartier (`PhaseOut`); label in de webshop, geen levertijd en geen voorraadmelding; 301 naar hoofdproduct of categorie; filter, bulk en waarschuwingen in de app; dashboardtaak voor een uitlopend onderdeel van een samengesteld product dat op is (ADR 0187, Melding: TAK-0589).
