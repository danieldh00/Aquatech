# Bestelling wijzigen: EPC-QR en betaallink-drempel (TAK-0041, deel 2b)

## Wat er staat
- De PDF van een bijfactuur (toegevoegd artikel op een betaalde bestelling) toont onder de betalingstekst een EPC-QR met bedrag, IBAN en factuurnummer als omschrijving. Zonder geldig IBAN in Facturen > Instellingen geen QR.
- Nieuwe instelling Facturen > Instellingen "Betaallink op bijfactuur vanaf (€)" (`supplement_pay_link_from_cents`, leeg = nooit). Vanaf dat bedrag krijgt de bijfactuurmail ook de betaallink.
- QR wordt getekend uit de modulematrix van `bacon/bacon-qr-code` (al aanwezig via Fortify, nu direct in composer.json); geen nieuwe pakketten in de lock.

## Wat nog niet
- Toevoegen na verzending of facturering (bestelling heropenen, nalevering of afhalen) en blokkade picken bij open bijfactuur (TAK-0042).
- Bestelscherm met alle facturen en openstaand bedrag.
- Klant wijzigt zelf: deel 3.

## Keuzes van de bouwer
- QR alleen op bijfacturen, niet op gewone facturen (geen gedragswijziging elders).

## Handwerk voor de eigenaar
Geen.
