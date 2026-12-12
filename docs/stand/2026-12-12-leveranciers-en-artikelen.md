# Stand 2026-12-12: leveranciers en artikelen (golf 2)

## Wat er staat
- **Domein `Suppliers`** (`backend/app/Domains/Suppliers/`): leveranciers met contactpersonen; lijst met zoeken, archief en pagina's; toevoegen, wijzigen, archiveren, terugzetten en verwijderen (alleen als niets hem gebruikt). Recht `voorraad`. Migratie 0140.
- **Domein `Articles`** (`backend/app/Domains/Articles/`): artikelen en artikelgroepen met subartikelen, sprekende codes met codevoorstel, oude nummers, leveranciers per artikel (met voorkeursleverancier), verpakkingen (ook verpakking in verpakking, hoogstens drie niveaus), categorieën (drie niveaus), merken, soorten en eenheden, prijsfactor met afronding en automatische verkoopprijs. Recht `voorraad`; de prijsfactor opslaan vraagt `beheer`. Migraties 0160-0162.
- **Schermen** in de SPA, menugroep Artikelen: Artikelen (KPI's, zoeken, categorie, leverancier, keuzelijst *Toon*), Artikel, Leveranciers, Indeling en Prijsfactor.
- **Besluit:** ADR 0023.

## Wat nog niet
- Voorraad (stand, minimum, locatie, mutaties, reserveringen): domein Voorraad, blok 0230.
- Afbeeldingen en PDF's bij artikelen, de pagina Import/export (Excel-export, artikelen importeren, importsjabloon), bestaande codes omzetten en samenvoegen tot een artikelgroep.
- Kortingsregels en prijslijsten van leveranciers, btw-controle van leveranciers (bij Inkoop).
- De import van de gegevens uit de oude database.

## Keuzes van de bouwer
Alle in ADR 0023. Daarnaast:
- Checkboxen en keuzerondjes zijn overal minstens 24 px (gedeelde regel in `src/assets/main.css`).
- De layoutcontrole in e2e telt een lange waarde in een invoerveld niet meer als afgekapte inhoud (een veld schuift zijn eigen tekst).

## Handwerk voor de eigenaar
- Geen. De migraties draaien bij de uitrol mee; er is geen servertaak nodig.
