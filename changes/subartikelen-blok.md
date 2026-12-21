---
titel: Subartikelen-blok overzichtelijker en naam direct aanpasbaar
---

## Nieuws
- [artikelen] Het blok Subartikelen is compacter: naam en optiewaarde pas je direct in de rij aan, Kopiëren, Verplaatsen en Losmaken zitten in een ⋯-menu en de volgorde zet je met het handvat.
- [artikelen] De optiewaarde in de dropdown en de naam worden precies zo opgeslagen als je ze typt (bijvoorbeeld "16 mm x 1/2"); de automatische maataanduiding is weg.
- [artikelen] Een nieuw subartikel invullen springt niet meer en geeft geen foutmelding over het hoofdproduct meer.

## Changelog
- Melding: TAK-0323: `POST /api/articles/{group}/sub-items` geeft naast de groep ook `created_id`; het scherm "Nieuw subartikel" nam de groep voor het concept en probeerde die te archiveren/verwijderen (422). Het concept wordt pas opnieuw gemaakt als het typen stopt. Subartikelen-blok herontworpen (⋯-menu, statuslabel, mobiele kaartweergave).
- Melding: TAK-0324: `SizeFormat::normalize` niet meer toegepast bij opslaan/kopiëren/samenvoegen/koppelen van optiewaarden, bij de standaardnaam van een subartikel en in de webshop-weergave; alleen de handmatige omzetter "Maten omzetten" gebruikt het nog.
- Melding: TAK-0325: nieuwe route `PUT /api/articles/{id}/name` (`RenameArticleController`) en inline bewerken van Naam in het blok Subartikelen.
