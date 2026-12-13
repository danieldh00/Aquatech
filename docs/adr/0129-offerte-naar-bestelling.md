# ADR 0129: Geaccordeerde offerte omzetten naar een bestelling

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-13 · **Vult aan:** ADR 0070 (offertes), ADR 0046 (webshopbestellingen), ADR 0128 (klantorder → leveranciersbestelling)

## Context
De oude app kon een geaccordeerde offerte omzetten naar een bestelling (`verkoop/quote-orders.js`): dezelfde regels en bedragen, op rekening, met reservering van de voorraad die er is en de rest in backorder. De nieuwe stack had dit nog niet, en daardoor zette een offerte ook geen leveranciersbestelling klaar (ADR 0128).

## Besluit
Zoals in de oude app; de route hangt aan de offerte, het maken van de bestelling zit in het domein Webshop.
- **Route**: `GET|POST /api/quotes/{id}/order` (bestaande offertegroep: inloggen, limiet, recht `offertes`, module offertes). Omzetten vraagt ook recht `beheer`, zoals in de oude app; lezen alleen `offertes`.
- **Weigeren (409)**: `not_accepted` (status niet akkoord), `already_converted`, `has_work_order` (er is al een werkorder; ook de automatische werkorder bij akkoord), `has_invoice` (een niet-gecrediteerde factuur of aanbetalingsfactuur), `empty`, `totals_mismatch` (regels tellen niet op tot de totalen van de offerte: excl. btw exact, incl. btw binnen een cent per regel). De offerte wordt in de transactie vergrendeld (`QuoteBook::lock`) en een unieke index (`web_orders_one_per_quote`, migratie 0487) houdt het bij één bestelling.
- **Bedragen**: alleen uit de offerte, nooit opnieuw geprijsd (`QuoteOrderConverter`). Regels die meetellen (niet optioneel of niet gekozen) komen mee met prijs en btw; btw verlegd = 0%. Een regel met een gebroken aantal (2,5 m, 1,5 uur) wordt 1 × het regelbedrag met het aantal in de naam en reserveert niets. De korting staat als één regel per btw-tarief (verschil tussen regels en grondslag), zodat de bestelling exact de totalen van de offerte heeft.
- **Bestelling** (`QuoteOrderPlacer`): status nieuw, betalen op rekening, verzendmethode eigen transport zonder kosten, notitie "Uit offerte <nummer>", `web_orders.quote_id`. Klant, e-mail, telefoon, factuur- en afleveradres uit de offerte; zakelijk bij btw verlegd of klantgroep zakelijk. Vrije voorraad wordt gereserveerd (`OrderStock::reserveAvailable`), de rest wacht; het antwoord noemt per artikel gevraagd en gereserveerd.
- **Daarna**: na de transactie `WebOrderPlaced`, dus ook leveranciersbestellingen (ADR 0128) worden klaargezet. Audit `offerte_omgezet`. De webshopbestelling toont `quote_id`.
- **Scherm**: kaart *Bestelling* op de offerte (`QuoteOrderCard`), alleen bij een geaccordeerde offerte of als er al een bestelling is; knop *Omzetten naar bestelling* alleen met `beheer`.

## Gevolgen
- Met de automatische werkorder aan (standaard) heeft elke geaccordeerde offerte een werkorder en weigert omzetten; dat is gelijk aan de oude app (één route per offerte). Wie liever een bestelling wil verwijdert eerst de werkorder.
- De import van oude bestellingen legt de koppeling met de offerte nog niet (`quote_id` blijft leeg).
- Een backorderreden per regel bij het omzetten is er niet; de bestelling staat gewoon open met wat niet gereserveerd kon worden.

## Changelog
- Nieuwe stack (ADR 0129): migratie 0487 (`web_orders.quote_id` + unieke index); routes `GET|POST /api/quotes/{id}/order`; kaart Bestelling op de offerte.
