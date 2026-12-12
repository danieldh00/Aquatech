# Cutover-checklist

Volgorde bij de overstap van de oude app naar de nieuwe stack (ADR 0021). Elke stap draait als servertaak, nooit als los commando.

## Mail en inloggen (ADR 0013, 0019, 0047)
1. `php artisan mail:import-oud --dry-run --sleutelbestand=<hoofdsleutel oude app>`: controleer dat tenant, client, afzender en geheim gevonden zijn.
2. `php artisan mail:import-oud --sleutelbestand=<hoofdsleutel oude app>`.
3. Beheer > Instellingen > *Testmail sturen*, of `php artisan mail:test <adres>`. Pas verder als de testmail binnen is.
4. Daarna pas de mails "wachtwoord instellen" versturen (uitnodigen in Gebruikers en op de klantkaart).
5. Komt een mail niet aan: `php artisan gebruikers:wachtwoordlink <e-mail>` toont de link zonder mail.
