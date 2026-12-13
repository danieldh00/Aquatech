# ADR 0127: Prijslijst van een leverancier, de rest

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-13 · **Vult aan:** ADR 0035 (inkoop, prijslijsten)

## Context
Melding TAK-0015 (oude app) had bij het inlezen van een prijslijst ook: kortingen per categorie of artikel, een ingangsdatum in de toekomst, onbekende codes koppelen of toevoegen en artikelen archiveren die niet meer in de lijst staan. ADR 0035 nam alleen het inlezen met één korting mee en liet de rest open; de klaargezette prijzen uit de oude database werden alleen geteld.

## Besluit
Alles zoals in de oude app, binnen de bestaande `PriceListImport`.
- **Kortingsregels** (`supplier_discount_rules`, migratie 0274): per leverancier een korting voor één artikel of één categorie. Rangorde bij een brutoprijs: artikel > categorie > bovenliggende categorie (omhoog tot de bovenste) > korting van deze lijst > standaardkorting van de leverancier. Een nettoprijs in de lijst gaat altijd voor. Bewerken in het venster van de leverancier (`GET|PUT /api/purchasing/suppliers/{id}/discount-rules`, het artikel op code); de controle toont per regel de korting en de bron.
- **Ingangsdatum** (`effective_on`, hoogstens twee jaar vooruit; leeg of vandaag = meteen): later = elke nieuwe of gewijzigde prijs wacht in `supplier_price_changes` (één per artikel en leverancier, een nieuwere lijst vervangt hem). De ronde `inkoop-prijswijzigingen` (elk uur) voert ze op de dag zelf door langs dezelfde weg als het inlezen (koppeling, onthouden lijstprijs, artikelprijs bij de voorkeursleverancier, verkoopprijs via de factor). Een prijs die meteen ingaat ruimt een wachtende voor hetzelfde artikel op. Overzicht en schrappen: `GET /api/purchasing/price-changes`, `DELETE …/{id}`.
- **Onbekende codes**: nooit automatisch. De controle stelt hoogstens drie artikelen voor op de omschrijving (woordovereenkomst ≥ 0,4; niet gearchiveerd, geen artikelgroep, nog niet bij deze leverancier). De gebruiker kiest per regel koppelen (`links`) of toevoegen (`creates`): code = artikelnummer van de leverancier, eenheid st, prijsfactor, niet in de webshop, notitie met de leverancier; een EAN alleen als hij geldig en vrij is.
- **Vervallen artikelen**: artikelen die een eerdere lijst van deze leverancier prijsde maar die niet in deze lijst staan. Archiveren (`archive`) alleen zonder andere leverancier. Een eerste lijst met dezelfde prijs onthoudt die prijs nu ook, zodat dit en *met de hand aangepast* daarna werken.
- **Overname**: `inkoop:import-oud` neemt kortingsregels (artikel of categorie die meekwam) en klaargezette prijzen mee.

## Gevolgen
- Kortingen hebben twee decimalen (de oude app bewaarde er vier); voor inkoopkortingen genoeg.
- Een nieuw artikel uit een prijslijst heeft nog geen categorie of soort; het verschijnt onder *Zonder categorie*.
