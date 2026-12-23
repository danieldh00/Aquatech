---
titel: Offertes: inhoud van een post tonen en fouten opgelost
---

## Nieuws
- [offertes.inzien] Offerte Installatie: met "Inhoud tonen aan klant" ziet de klant per post het aantal, de eenheid en de naam van de artikelen. Prijzen, uren, kosten en notities blijven intern. Per artikel kun je "Tonen" uitzetten. Ook in te stellen op een installatiesjabloon.
- [offertes.inzien] Offerte Installatie: een losse materiaalregel met installatietijd telt nu vanzelf mee als arbeid: in de uren, het bedrag en op de werkorder.
- [offertes.inzien] Offerte Installatie: elke artikelregel in een post toont materiaal + arbeid = totaal, en hoeveel er op voorraad is.
- [offertes.inzien, werkorders.inzien] Op een offerte Installatie en op de werkorder heet het adres nu "Werkadres".
- [offertes.inzien] Het blok "Bestelling" staat direct na Akkoord op een offerte Handel.
- [instellingen.inzien] Installatiesjablonen: "Kiezen uit" staat in dezelfde volgorde als Indeling.
- [offertes.inzien] Versturen, link maken, status wijzigen en kopiëren slaan eerst op wat je net hebt getypt. Lukt dat niet, dan zie je een melding.
- [offertes.inzien] Een offerte uit een plan houdt zijn plan na het opslaan.
- [offertes.inzien] Verwijderde verzendkosten komen niet vanzelf terug. "Btw verlegd" uitzetten geeft de regels hun eigen btw terug.
- [facturen.inzien] Een eindfactuur kan pas als de aanbetalingsfactuur geen concept meer is, zodat de aanbetaling niet dubbel wordt gerekend.

## Changelog
- Quotes: findings of the code review solved with tests (Melding: TAK-0383): plan link kept on save, save before every action, draft deposit blocks the final invoice, automatic deposit invoice resumes after an error, real VAT rate kept with reverse charge, removed shipping line stays away, template prices kept for a user who may not see them, no line prices in the public answer with layout "totaal", deposit limits validated, planned days recalculated with the options the customer chose, no empty final invoice.
- `Quotes/Installation/PostContents` decides what the customer reads of a post (Melding: TAK-0410).
- Labour of loose material lines in a generated line (Melding: TAK-0362); total with labour and free stock per row of a post (Melding: TAK-0361).
- Label "Werkadres" on Installatie quotes and work orders (Melding: TAK-0398).
- Order block right after acceptance and choice categories in tree order (Melding: TAK-0409).
