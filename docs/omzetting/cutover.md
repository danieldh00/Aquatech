# Cutover-checklist

Volgorde bij de overstap van de oude app naar de nieuwe stack (ADR 0021). De eigenaar voert geen losse servercommando's uit: alles wat bij de overstap moet gebeuren draait vanzelf bij de eerste start, of als servertaak.

## Automatische eerste-start-stap
De migrate-container (`ops/docker/app/entrypoint.sh`, case `migrate`) draait na `php artisan migrate` de overnames uit de oude database. Elke overname is idempotent, draait met `--auto` (eenmalig, nooit een fout die de start stopt) en toont zijn uitkomst in Beheer.
- `mail:import-oud --auto` (ADR 0047): Graph-gegevens en het versleutelde clientgeheim.
- `voorraad:import-oud --auto` (ADR 0037): voorraadstanden, minimum, locatie, open lagen, mutaties en open reserveringen. Wacht tot de artikelen er zijn.
- `inkoop:import-oud --auto` (ADR 0036): inkooporders met regels, afgewezen voorstellen, prijslijstgeschiedenis en lijstprijzen. Wacht tot artikelen en leveranciers er zijn.
- `klanten:import-oud --auto` (ADR 0023) en `artikelen:import-oud --auto` (ADR 0042): lezen uit het oude schema in dezelfde database (`LEGACY_DB_SCHEMA`), één keer (instellingen `customersImport` en `articlesImport`). Een mislukte stap wordt niet onthouden en de volgende start probeert opnieuw; alles is idempotent.
- `facturen:import-oud --auto` (ADR 0050): facturen met regels, nummers en opgeslagen totalen; wacht tot de klanten er zijn (`invoicesImport`).
- Elke volgende `*:import-oud` (bestellingen, ...) komt hier ook bij met `--auto`, in de volgorde van de afhankelijkheden. Een import zonder `--auto` blijft alleen de terugval met de hand.
- Voortgang per stap: `GET /api/admin/overname` (recht `beheer`; alleen aantallen). Een scherm erbij in Beheer volgt na mockup-opties.

**Voorwaarden in de opstelling (onderdeel van de VPS-verhuizing, servertaak):**
- `LEGACY_DB_SCHEMA` wijst naar het oude schema en de rol `app_migrate` mag daarin `SELECT`.
- Het sleutelbestand van de oude app (`AQUATECH_MASTER_KEY_FILE`) is **alleen-lezen gemount in de migrate-container** en `LEGACY_MASTER_KEY_FILE` wijst ernaar. Zonder sleutel komen tenant, client en afzender wel mee, maar het clientgeheim niet (Beheer toont dan "niet gelezen"), en de volgende start probeert het opnieuw.

Volgorde: mail, klanten, artikelen en leveranciers, voorraad, inkoop, bestellingen, facturen (`Status\Takeover::STEPS` en `entrypoint.sh` houden dezelfde lijst). Voorraad en inkoop slaan stil over zolang de artikelen ontbreken en proberen het bij de volgende start opnieuw; daarna nooit meer. Terugval met de hand: `php artisan voorraad:import-oud --dry-run` en `php artisan inkoop:import-oud --dry-run`, daarna zonder `--dry-run`.

## Mail en inloggen (ADR 0013, 0019, 0047)
1. Controleer in Beheer > Instellingen > *E-mail* dat de overname "compleet" meldt en het geheim is overgenomen.
2. *Testmail sturen*. Pas verder als de testmail binnen is.
3. Daarna pas de mails "wachtwoord instellen" versturen (uitnodigen in Gebruikers en op de klantkaart).
4. Terugval met de hand (alleen als servertaak): `php artisan mail:import-oud --dry-run --sleutelbestand=<pad>`, daarna zonder `--dry-run`; `php artisan gebruikers:wachtwoordlink <e-mail>` toont een link zonder mail.

## Webshop (ADR 0048)
- De Node-shop krijgt een shopsleutel (`shp_`) en stuurt `X-Shop-Visitor` en, na inloggen, `X-Shop-Session` mee.
- Klanten met een account in de oude shop zetten hun wachtwoord opnieuw via *Wachtwoord vergeten* (de oude scrypt-hashes komen niet mee).
