# ADR 0083: Klantportaal (Mijn portaal)

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0017 (portaal in golf 4), ADR 0080, ADR 0081

## Besluit
- **Eigen domein `Portal`** (`backend/app/Domains/Portal`) zonder eigen tabel: het portaal leest offertes, werkorders, facturen en plannen van de klant die bij het ingelogde account hoort (`customers.user_id`). Geen klantkaart bij het account = 404, nooit een lege lijst van een ander.
- **Routes** onder `/api/portal` met `auth:sanctum`, recht `portaal` en module `portaal`; limiet 120/min (`portaal`), antwoorden met `no-store`. Een id uit de URL wordt altijd samen met de klant opgezocht (`ownQuote`, `ownWorkOrder`, `ownInvoice`): van een ander = 404.
- **Wat de klant ziet**: offertes behalve concept, werkorders met afspraakstand, stappen, opleverrapport en alleen foto's met *Klant ziet* (ADR 0081: standaard intern), facturen definitief of betaald (PDF), plannen die niet verwijderd of gearchiveerd zijn. Nooit uren, materiaalverbruik, interne notitie of kostprijs.
- **Hergebruik in plaats van een tweede kopie**: de offerte in het portaal gebruikt hetzelfde scherm als de openbare offertelink (`OpenbareOfferteView` met een andere bron) en dezelfde `QuoteFlow::respond`, met `via: 'portaal'` en de `user_id` in het bewijs. Afspraak bevestigen loopt via `Appointments::respond` met `via: 'portaal'`. Reageren heeft een eigen limiet (10/min, `portaal-reactie`).
- **Geen import nodig**: het portaal heeft geen eigen gegevens. Reacties en afspraakantwoorden uit de oude app komen al mee met de offertes (ADR 0070) en werkorders (ADR 0080/0081).

## Niet in deze stap
Factuur online betalen (Mollie, oude migratie 84), meldingen met foto's, seizoensherinneringen en het installatiedossier per locatie. Die volgen als eigen stap; tot dan staan ze alleen in de oude app.

## Overstap
`/app/portaal` in `ops/docker/web/spa-routes.conf` zetten (zie `docs/omzetting/cutover.md`).
