# Webshop-beheer 1-op-1 met de oude app (13 december 2026)

## Klaar
- PR 776: Webshopbestellingen met tabbalk (Bestellingen, Te picken, Backorders, Retouren, Rapportage, Zoektermen, Funnel), Excel-export van de bestellingen, Rapportage (omzet, FIFO-inkoop, brutowinst, marge, retouren) en eigen tellers voor Zoektermen en Funnel (`shop_search_misses`, `shop_funnel_days`; alleen tellers, geen bezoekersgegevens).
- Deze PR: Levermethodes en Zakelijke kortingen met de teksten en knoppen van de oude app, DPD verzendlabels in één kaart zoals oud, nieuw scherm Beheer > Webshop > Betalen (online aan/uit, op rekening voor iedereen/zakelijk/nooit, onbetaalde bestelling vasthouden in uren). Instelling `shopPaymentOptions` via `GET|PUT /api/webshop/payment`; `OrderPlacer` en `UnpaidOrders` volgen haar; de overname van de oude `shopPayment` neemt `online`, `onAccount` en `holdHours` mee.

## Koppelpunt voor de Node-shop
De shop meldt na toestemming van de bezoeker `POST /api/shop/events` (stap uit `ShopFunnel::SHOP_STEPS`) en `POST /api/shop/search-misses` ({term}). Bestellen, betalen en registreren telt de API zelf. Niets wordt voor toestemming geladen.

## Nog open (backend ontbreekt of bewust later)
- Betalen: op rekening vasthouden in dagen, betaalherinnering na een uur, betaalmethoden in de voet, Mollie-sleutel en webadres blijven onder Instellingen.
- Eigen webshop (startpagina, bestellen, Planner-kopje), Google Analytics, Microsoft Clarity: horen bij de Node-shop.
- Te picken: klantnaam, gecombineerde pakbon, pillen voor dropshipping en opmerking. Backorders: kolommen Klant en Verwacht, blok Bestellingen bij leveranciers. Bestellingen: archiefkeuze. Retouren: Excel en introtekst.
- Orderdetail, Verzenden (opbouw in één kaart zoals oud) en Zoekmachines zijn niet beeld voor beeld vergeleken.

## Verzenden (volgende PR)
Verzenden staat nu als één kaart "Verzending" met de oude introtekst, Afhalen eerst (met het standaardgewicht), daarna DPD, Pallet en Eigen transport als omlijnde blokken, en de knop "Verzending opslaan" links, zoals in de oude app.
