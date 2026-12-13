# Webshop-beheer 1-op-1 met de oude app (13 december 2026)

## Klaar
- PR 776: Webshopbestellingen met tabbalk (Bestellingen, Te picken, Backorders, Retouren, Rapportage, Zoektermen, Funnel), Excel-export van de bestellingen, Rapportage (omzet, FIFO-inkoop, brutowinst, marge, retouren) en eigen tellers voor Zoektermen en Funnel (`shop_search_misses`, `shop_funnel_days`; alleen tellers, geen bezoekersgegevens).
- Deze PR: Levermethodes en Zakelijke kortingen met de teksten en knoppen van de oude app, DPD verzendlabels in één kaart zoals oud, nieuw scherm Beheer > Webshop > Betalen (online aan/uit, op rekening voor iedereen/zakelijk/nooit, onbetaalde bestelling vasthouden in uren). Instelling `shopPaymentOptions` via `GET|PUT /api/webshop/payment`; `OrderPlacer` en `UnpaidOrders` volgen haar; de overname van de oude `shopPayment` neemt `online`, `onAccount` en `holdHours` mee.

## Koppelpunt voor de Node-shop
De shop meldt na toestemming van de bezoeker `POST /api/shop/events` (stap uit `ShopFunnel::SHOP_STEPS`) en `POST /api/shop/search-misses` ({term}). Bestellen, betalen en registreren telt de API zelf. Niets wordt voor toestemming geladen.

## Nog open (backend ontbreekt of bewust later)
- Betalen: op rekening vasthouden in dagen, betaalmethoden in de voet, Mollie-sleutel en webadres blijven onder Instellingen.
- Eigen webshop (startpagina, bestellen, Planner-kopje), Google Analytics, Microsoft Clarity: horen bij de Node-shop.
- Te picken: klantnaam, gecombineerde pakbon, pillen voor dropshipping en opmerking. Backorders: kolommen Klant en Verwacht, blok Bestellingen bij leveranciers. Bestellingen: archiefkeuze. Retouren: Excel en introtekst.
- Orderdetail, Verzenden (opbouw in één kaart zoals oud) en Zoekmachines zijn niet beeld voor beeld vergeleken.

## Verzenden (volgende PR)
Verzenden staat nu als één kaart "Verzending" met de oude introtekst, Afhalen eerst (met het standaardgewicht), daarna DPD, Pallet en Eigen transport als omlijnde blokken, en de knop "Verzending opslaan" links, zoals in de oude app.

## Zendingen bij een bestelling en Zoekmachines
- Orderdetail heeft een kaart "Zendingen": per zending nummer, moment, wie, vervoerder en een volgcode die je kunt invullen of wissen (`PUT /api/orderpick/orders/{order}/shipments/{shipment}/tracking`, recht `orderpick`, audit `orderpick.tracking_set`), plus "Alles wat leverbaar is verzenden" (hergebruikt de pick-API).
- Zoekmachines heeft de oude introtekst, het vinkje "Zoekmachines mogen de webshop opnemen" en de knop "Zoekmachines opslaan".
- Nog open uit de functie-inventaris: voorraadmelding, betalingsherinnering onbetaalde bestelling, reservering op rekening vrijgeven (accountHoldDays), bulk-pakbonnen, VIES per bestelling, zakelijke aanvraag goedkeuren plus mail, handmatig status/factuur bij een bestelling, orderpick Ontvangen en Tellen plus offline picken.

## Betalingsherinnering (PR 5)
- Betalen heeft het vinkje "Eén herinnering sturen bij een niet afgeronde betaling" (standaard aan, `payment_reminder` in `shopPaymentOptions`; de overname neemt `shopPayment.paymentReminder` mee).
- Ronde `OrderPaymentReminders` (elke 10 min): online bestelling nog onbetaald, ouder dan een uur en nog binnen het vasthouden, één mail (`OrderPaymentReminderMail`) met de bestellink; eenmalig via `web_orders.payment_reminder_sent_at` (migratie 0489). Zonder mailinstelling of webadres gaat er niets uit.

## Deel 2: voorraad vasthouden (ADR 0138)
- Betalen heeft het veld "Voorraad reserveren bij bestelling op rekening (dagen)". Een ronde van 5 minuten geeft de voorraad van onbetaalde online bestellingen (na 30 min) en bestellingen op rekening (na de dagen) vrij; naar de betaalpagina gaan of betalen legt hem opnieuw vast.
- Het orderdetail toont tot wanneer de voorraad vastligt of wanneer hij is vrijgegeven.

## Deel 2: voorraadmelding, zakelijke aanvraag, btw-controle (ADR 0139)
- Voorraadmelding: `POST /api/shop/stock-alerts` (de Node-shop moet die vanaf een uitverkochte productpagina aanroepen), ronde elke 15 min, mail zodra er voorraad is.
- Zakelijke aanvraag: Goedkeuren/Afwijzen op de klantkaart, mail naar het bedrijfsadres bij een nieuwe aanvraag.
- Btw per bestelling: nummer en VIES-uitkomst in het orderdetail, knop Opnieuw controleren.

## Deel 2: bulk-pakbonnen en factuur bij verzenden (ADR 0140)
- Te picken: selectievakjes, "Alle klare kiezen", "Pakbonnen maken (n)" geeft één PDF en zet het label "Pakbon afgedrukt". Dropshipping-bestellingen en bestellingen die op voorraad wachten doen niet mee (geen PDF-samenvoeger; de eigen pakbon van de klant print je in Orderpick). Bekend verschil met oud: geen kolommen backorder/verwacht op de bulk-pakbon.
- Factuur: een bestelling op rekening krijgt zijn factuur bij het volledig verzenden; het orderdetail toont hem en heeft "Factuur maken".
- Handmatig status: bewust niet gebouwd, de status afgerond bestaat niet meer (ADR 0046); verzenden, volgcode per zending en annuleren zijn er.
