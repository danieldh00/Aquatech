# Stand 2026-12-12: Klanten en debiteuren (golf 3, vooruitgetrokken)

## Wat er staat
- **Domein `Klanten`** (`backend/app/Domains/Klanten/`), besluit in ADR 0022:
  - Tabel `customers` (migratie 0110): klantgegevens, klantgroep, KvK, btw-nummer met de laatste VIES-uitkomst, groothandel met korting in basispunten, betaaltermijn, documenttaal, herinneringen uit, archief, en `user_id` naar het inlogaccount. E-mail uniek per organisatie (zonder hoofdletters).
  - Tabel `debtors` (migratie 0111): debiteurnummer per organisatie vanaf 1000, koppeling met klant of webshopklant, herkomst. `DebtorRegistry::ensure` voor het domein Facturen.
  - Routes met recht `klanten`: `GET|POST /api/customers`, `GET|PUT /api/customers/{id}`, `POST …/archive|restore`, `POST …/vat-check`, `GET /api/customers/vat-lookup`, en alleen met `beheer`: `POST …/invite`, `POST …/login/disable|enable`, klantgroep en groothandel. Routes met recht `facturen`: `GET /api/debtors`, `GET|PUT /api/debtors/{id}`. Auditregels `klanten.*`.
  - VIES via de REST-API van de Europese Commissie (`VatChecker`), met een eigen limiet van 20 per minuut.
- **Schermen** `/app/klanten` (lijst met zoeken, filters en paginering, nieuwe klant), `/app/klanten/{id}` (klantkaart met inlog, btw-controle, groothandel, debiteur, archief) en `/app/debiteuren`, met een menugroep *Verkoop*.
- Paden staan in `spa-routes.conf` en de rooktest. De omgezette routes en de tabel `debtors` staan op `omgezet` in de omzetlijst. Het domein is bevroren in `hub/`.

## Wat nog niet
- Bulkacties, import uit Excel, privacy-export en anonimiseren, de klantkeuze in offertes en werkorders, "bekijken als klant": `open` in de omzetlijst.
- PDOK-controle van het adres (nu vrije tekst) en openstaande bedragen per debiteur (met Facturen).
- Import van bestaande klanten en debiteuren uit de oude database (blok 0900).
- Een mockup is niet gemaakt: de schermen volgen de opbouw van Gebruikers en Nieuws (ADR 0018).

## Keuzes van de bouwer
- Klanten in een eigen tabel, inlog als gewoon account met de rol `klant` (ADR 0022).
- Archiveren in plaats van verwijderen; een klant met inlog eerst uitschakelen.
- Een controle vanuit het formulier (`vat-lookup`) schrijft niets; alleen de knop op de kaart en opslaan bewaren de uitkomst.

## Handwerk voor de eigenaar
- Geen. De migraties draaien bij de uitrol mee.
