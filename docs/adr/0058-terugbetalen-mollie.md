# 0058 Terugbetalen via Mollie in de nieuwe stack

Datum: 2026-12-12. Status: aangenomen.

## Context
De oude app betaalt terug via `webPayments.refund` (eerst vastleggen, dan Mollie, dan afronden, plus afstemmen). In de nieuwe stack heeft de app-container geen uitgaand verkeer; alleen queue en scheduler mogen naar buiten (`ops/compose.yaml`).

## Besluit
- Tabel `web_order_refunds` (migratie 0481): per terugbetaling de Mollie-betaling, bedrag in centen, status `aangevraagd` → `bezig` → `terugbetaald` of `mislukt`, foutmelding, pogingen.
- Aanvragen schrijft alleen de rij (bestelling op slot; bedrag hoogstens wat die ene betaling nog heeft). De queue-job `ProcessRefund` stuurt hem na de commit naar Mollie. Een mislukte terugbetaling houdt geen geld vast.
- Nooit dubbel: de rij-id gaat mee als `metadata.refund_id` én `Idempotency-Key`; vóór het aanmaken zoekt de job een eerdere terugbetaling met die referentie bij Mollie.
- Mollie onbereikbaar: rij blijft `aangevraagd`, de scheduler (elke 15 min, `Refunds::reconcile`) probeert opnieuw; na 5 pogingen of bij een weigering (4xx) `mislukt` met de melding van Mollie. Rijen `bezig` worden bij Mollie nagevraagd.
- Bij `terugbetaald`: audit en event `WebOrderRefunded` (voor Facturen).
- Poort `RefundGateway` (uitvoering `MollieRefunds`, sleutel `mollieApiKey` uit de instellingen, per aanroep gelezen). Beheer: `GET|POST /api/webshop/orders/{order}/refunds` (recht `beheer`), ook zonder retour (betaling na annuleren, coulance).

## Nog niet
- Automatisch terugbetalen van een betaling die binnenkomt na annuleren (nu met de hand via dezelfde route).
- Annuleren van een betaalde bestelling met terugbetaling in één stap.
