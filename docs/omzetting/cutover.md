# Cutover-checklist

Volgorde bij de overstap van de oude app naar de nieuwe stack (ADR 0021). Elke stap draait als servertaak, nooit als los commando.

## Mail en inloggen (ADR 0013, 0019, 0047)
1. `php artisan mail:import-oud --dry-run --sleutelbestand=<hoofdsleutel oude app>`: controleer dat tenant, client, afzender en geheim gevonden zijn.
2. `php artisan mail:import-oud --sleutelbestand=<hoofdsleutel oude app>`.
3. Beheer > Instellingen > *Testmail sturen*, of `php artisan mail:test <adres>`. Pas verder als de testmail binnen is.
4. Daarna pas de mails "wachtwoord instellen" versturen (uitnodigen in Gebruikers en op de klantkaart).
5. Komt een mail niet aan: `php artisan gebruikers:wachtwoordlink <e-mail>` toont de link zonder mail.

## Webshopbestellingen (ADR 0049)
Na de overname van klanten en artikelen, in dezelfde automatische eerste-start-stap als de mail (`php artisan webshop:import-oud --auto` in de entrypoint van de migrate-container).
1. De stap wacht zelf tot er klanten en artikelen zijn en draait één keer; de aantallen staan in de instelling `webshopImport`.
2. Handmatig als terugval: `php artisan webshop:import-oud --dry-run` en daarna zonder `--dry-run`. Opnieuw draaien is veilig en koppelt klanten en artikelen die eerder ontbraken.
3. Controle: het aantal bestellingen in Beheer > Webshop-bestellingen is gelijk aan dat in de oude app, min `orders_unreadable` en `number_clashes` uit het rapport.
