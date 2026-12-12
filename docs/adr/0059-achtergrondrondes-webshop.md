# 0059 Achtergrondrondes webshop: vervallen, verzendmail, labels opruimen

Datum: 2026-12-12. Status: aangenomen.

## Besluit
- De rondes staan in `backend/routes/console.php` (`Schedule::call`, elk met een naam en `withoutOverlapping`) en draaien in de container `scheduler` (`schedule:work`). Geen servercommando voor de beheerder.
- **Onbetaalde bestellingen vervallen** (elk uur, `UnpaidOrders`): online, nieuw, niet betaald en ouder dan 24 uur (`holdHours` van de oude shop). Eerst Mollie opnieuw vragen; loopt een betaling nog, dan blijft de bestelling staan. Anders annuleren en reservering vrijgeven via `OrderCancellation` (dezelfde code als annuleren door een medewerker), audit `webshop.order_lapsed`. Ruimt ook een bestelling op die voorraad vasthoudt zonder betaalrij.
- **Verzendmail** (elke 5 min, `ShipmentMails`): één mail per zending (`web_order_shipments.mail_sent_at`, migratie 0521, eerst geclaimd, dan in de mailqueue). DPD wacht op de volgcode (hoogstens 2 uur), andere methodes en afhalen gaan meteen. Met volglink (`tracking.dpd.de`), deellevering of compleet, afhalen = "ligt klaar". Zonder mailinstellingen wordt niets geclaimd; zendingen ouder dan 3 dagen krijgen geen mail meer.
- **Geparkeerde DPD-labels** (elk uur, `ShippingLabels::sweepParked`): een geparkeerd label wordt alsnog bij zijn zending opgeslagen; daarna, of als de zending weg is, wordt het bestand verwijderd. Lukt opslaan na 7 dagen nog niet, dan weg met een foutregel in het log (het bevat een adres).

## Nog niet
- Betalingsherinnering na een uur, bevestigingsmails (ADR 0048), mail bij retourstatus.
