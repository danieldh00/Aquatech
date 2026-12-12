# Omzetting naar Laravel en Vue: gids

Voor wie aan de omzetting werkt. Het besluit staat in ADR 0010; dit is de korte werkwijzer. De doelarchitectuur staat in `docs/ARCHITECTUUR-NIEUW.md`.

## Fases

| Fase | Inhoud |
|---|---|
| 0 | Fundament: inloggen, 2FA, auditlog, mail, tests, hooks |
| 1 | Auth en gebruikers |
| 2 | Domein voor domein, in vier golven |
| 3 | Achtergrondtaken, mail en koppelingen |
| 4 | Cutover, samen met de VPS-verhuizing |
| 5 | Oude code opruimen |

Golven van fase 2:

| Golf | Inhoud |
|---|---|
| 1 | Platform (met de OAuth-inlog voor de AI-koppeling) |
| 2 | Stamgegevens |
| 3 | Verkoop en uitvoering |
| 4 | Webshopbestellingen, orderpick, planner en beheer (met de proef voor de webshop, ADR 0015) |

Schrijvers van samenhangende domeinen verhuizen samen, per golf.

## Zo verhuist een domein

1. **Bevriezen.** Het domein gaat op slot in de oude code; een vangrail blokkeert wijzigingen daar.
2. **Contract.** Leg de API vast: routes, velden, foutcodes. De Zod-schema's in de frontend volgen dit contract.
3. **Migraties.** Tabellen in het schema van Laravel, met de vooraf uitgedeelde nummers. Uuid, timestamptz, centen, `tenant_id`.
4. **Import met droogloop.** Een idempotente artisan-opdracht zet de gegevens over. Eerst de droogloop met tellingen, dan echt. De opdracht mag vaker lopen zonder dubbele rijen.
5. **Routes en tests.** Per route 401, 403, 404, 422 en het geslaagde geval.
6. **Scherm.** Eerst een mockup met 3 opties bij visueel werk. Bouwregels voor snelheid: ADR 0014.
7. **nginx-pad omzetten.** Eén regel in de nginx-include stuurt het schermpad naar de SPA.
8. **View voor de oude code.** De oude code leest het verhuisde domein via een alleen-lezen view en schrijft er nooit meer naar.
9. **Oude routes weg**, na akkoord van de eigenaar.

## Inventaris

De lijst van alles wat omgezet moet worden komt onder `docs/omzetting/` (volgt in een volgende PR). CI vergelijkt de inventaris met de oude app, zodat een nieuwe functie daar vanzelf op de omzetlijst komt. Wat niet meegaat staat in ADR 0017.

## Samenwerken

- Drie omzetthreads: één kernthread en twee domeinthreads (ADR 0018). Kernbestanden: `docs/ARCHITECTUUR-NIEUW.md`.
- Eén standbestand per PR in `docs/stand/`.
- Een keuze die op de eigenaar wacht: kies de adviesoptie, leg haar vast in een ADR en werk door. Alleen onomkeerbare stappen en workflow-PR's wachten.
- De oude app buiten het bevroren domein wordt gewoon doorontwikkeld, volgens `CLAUDE.md`.

## Besluiten

| ADR | Onderwerp |
|---|---|
| 0010 | Omzetting en fases |
| 0011 | Tenancy: `tenant_id` en één organisatie |
| 0012 | Brug: routering per pad, eigen schema, bevriezen |
| 0013 | Inloggen en 2FA |
| 0014 | Snelheid van de SPA |
| 0015 | Webshop blijft voorlopig |
| 0016 | Rekenkernen |
| 0017 | Wat wel en niet meegaat |
| 0018 | Werkwijze |
| 0019 | Mail via Microsoft Graph |
