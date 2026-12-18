# Nieuwe bestelling handmatig (TAK-0040, deel 2)

## Wat er staat
- Scherm Webshop > Bestellingen > "+ Nieuwe bestelling": klant zoeken, bron (WhatsApp/telefoon/e-mail/balie), referentie, contactpersoon, bericht, artikelen (ook verpakkingen en vrije regels met eigen prijs), levering/afhalen, verzendkosten, btw verlegd, interne notitie, bevestigingsmail.
- Prijsvoorbeeld via de server (geen geldberekening in de frontend), voorraad- en backorderhints.
- Concepten (tabel `order_drafts`, geen nummer, geen reservering) opslaan, hervatten en weggooien.
- Bevestigen maakt een bestelling met nummer `VO-JJJJ-NNNN` (op rekening, voorraad gereserveerd). Offerte-bestellingen krijgen nu ook `VO-`; webshopbestellingen blijven `WEB-`.
- Bestelling toont het blok "Ingevoerd door medewerker" (alleen voor medewerkers; niet in de klantweergave).
- Migraties 0491 (invoervelden op `web_orders`) en 0492 (`order_drafts`).

## Wat nog niet
- Betalen via betaallink, pin of contant bij handmatige bestellingen.
- Automatische bestelling bij online akkoord op een offerte, gecombineerde klantmail, gedeeltelijk omzetten, links offerte-bestelling-werkorder-factuur (volgende delen van TAK-0040).

## Keuzes van de bouwer
- Concept in aparte tabel in plaats van concept-status op `web_orders`, zodat KPI's en rapporten die op `web_orders` filteren niet vervuild raken en er geen gaten in de nummerreeks komen.
- Eigen reeks `VO-` voor handmatige en offertebestellingen.

## Handwerk voor de eigenaar
Geen.
