# Cutover-checklist

Volgorde bij de overstap van de oude app naar de nieuwe stack (ADR 0021). Elke stap draait als servertaak, nooit als los commando.

## Mail en inloggen (ADR 0013, 0019, 0047)
1. `php artisan mail:import-oud --dry-run --sleutelbestand=<hoofdsleutel oude app>`: controleer dat tenant, client, afzender en geheim gevonden zijn.
2. `php artisan mail:import-oud --sleutelbestand=<hoofdsleutel oude app>`.
3. Beheer > Instellingen > *Testmail sturen*, of `php artisan mail:test <adres>`. Pas verder als de testmail binnen is.
4. Daarna pas de mails "wachtwoord instellen" versturen (uitnodigen in Gebruikers en op de klantkaart).
5. Komt een mail niet aan: `php artisan gebruikers:wachtwoordlink <e-mail>` toont de link zonder mail.

## Opslag en achtergrondrondes (ADR 0056, 0059)
- Het volume `storage` (`ops/compose.yaml`, gekoppeld op `/var/www/html/storage` in `app`, `queue` en `scheduler`) moet bij de overstap en elke image-wissel blijven bestaan. Daarin staan onder `storage/app/private/orderpick-labels/` versleutelde kopieën van DPD-labels die nog niet in de database staan: zonder dit volume kan een herdruk een tweede (betaald) DPD-pakket bestellen. De scheduler ruimt ze zelf op (elk uur, na 7 dagen weg).
- Het volume hoort in de back-up van de server mee te gaan (klein: alleen geparkeerde labels en logs; geen andere bestanden).
- Uitgaand verkeer: alleen `queue` en `scheduler` zitten in het netwerk `egress`. Terugbetalen (queue) en de rondes (scheduler) gaan naar Mollie; **online betalen starten, de betaalstatus opvragen en DPD-labels maken draaien nu nog in `app`, dat geen uitgaand netwerk heeft**. Vóór de overstap: die aanroepen naar de queue verplaatsen, of `app` een begrensde uitgang naar Mollie en DPD geven (besluit in een ADR, wijziging in `ops/compose.yaml`).
- Rondes die vanzelf draaien zodra `scheduler` loopt (geen servertaak nodig): onbetaalde bestellingen laten vervallen (elk uur), terugbetalingen afstemmen (15 min), verzendmails (5 min), geparkeerde labels opruimen (elk uur).
