# ADR 0022: Klanten en debiteuren in de nieuwe stack

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0010, 0017 en 0020

## Besluit
- **Eigen tabel `customers`.** In de oude app is een klant een rij in `users` met een rol van het soort klant, ook zonder inlog. In de nieuwe stack is een klant een adresboekregel in `customers`; een klant die mag inloggen krijgt daarnaast een gewoon account in `users` met de rol `klant`, gekoppeld via `customers.user_id`. Het domein Team (ADR 0020) blijft zo alleen over medewerkers en accounts gaan.
- **Geen CRM.** Een klant heeft naam, contact, adres, klantgroep (particulier of zakelijk), KvK, btw-nummer met VIES-controle, groothandel met vaste korting (in basispunten), betaaltermijn, documenttaal en de keuze "geen betalingsherinneringen". Geen notities, contactmomenten of verkoopkansen.
- **Inlog geven:** de knop *Uitnodigen* maakt het account en stuurt de mail "wachtwoord instellen" van ADR 0020. Opnieuw sturen werkt als "wachtwoord kwijt". Uitschakelen beëindigt de sessies. Alleen met het recht `beheer`, net als klantgroep en groothandel; de rest van de kaart met het recht `klanten`.
- **Archiveren in plaats van verwijderen.** Een klant met een actieve of openstaande inlog wordt pas gearchiveerd als de inlog uit staat. Er wordt niets gewist.
- **Btw-nummer:** de server controleert bij VIES (REST-API van de Europese Commissie). Geldig, ongeldig of onbereikbaar wordt met het moment en de naam bij VIES bewaard. Een controle vanuit het formulier schrijft niets.
- **Debiteuren** (`debtors`, recht `facturen`): een debiteur ontstaat automatisch bij een definitieve factuur via `DebtorRegistry::ensure` (zoeken op klant, dan webshopklant, dan e-mail of naam). Nummers lopen per organisatie vanaf 1000. Op het scherm kunnen alleen de gegevens worden gecorrigeerd.

## Reden
Een klant zonder inlog als account was in de oude app een bron van uitzonderingen (geen wachtwoord, geen 2FA, rol van het soort klant). Een eigen tabel houdt klantgegevens en toegang gescheiden en past bij de eenmanszaak: het belangrijkste is een nette klantenlijst voor offertes, facturen en de webshop.

## Gevolg
- Bulkacties, Excel-import, privacy-export, anonimiseren, de PDOK-controle van het adres en de overname uit de oude database zijn afgerond in ADR 0024; wat hieronder daarover staat is daarmee achterhaald.
- Nog niet omgezet en dus `open` in de omzetlijst: bulkacties, import uit Excel, privacy-export en anonimiseren, de klantkeuze in offertes en werkorders (`/api/quote-customers`, `/api/workorder-customers`) en "bekijken als klant".
- Het adres is voorlopig vrije tekst. De PDOK-controle volgt met een gedeeld adresonderdeel.
- Het debiteurnummer begint vast bij 1000 tot het domein Instellingen een eigen startnummer geeft. Openstaande bedragen per debiteur volgen met het domein Facturen.
- De gegevens uit de oude database komen met de import (blok 0900) en de cutover over. Tot die tijd wijst een oude link `klanten/?id=` naar de nieuwe kaart, die het oude id nog niet kent. E-mailadressen worden bij de import in kleine letters gezet (uniek per organisatie).
- Het domein staat bevroren in `hub/` (`docs/omzetting/bevroren.json`).

## Aanvulling 2026-12-13: klanten verwijderen

"Niets wordt verwijderd" geldt niet meer voor een klant zonder stukken. Een beheerder kan een selectie definitief verwijderen (`POST /api/customers/bulk-delete`, wachtwoord opnieuw, strakke limiet `klanten-wissen`, audit met de verwijderde id's). Een klant met een inlog of waar een ander domein naar verwijst (alle foreign keys naar `customers`, uit de databasecatalogus; ook een Visma-koppeling van de debiteur) blijft bewaard (bewaarplicht). Controle en delete lopen in één transactie op vergrendelde klantrijen. Voor AVG-verzoeken blijft Wissen (anonimiseren) de route voor klanten mét stukken.
