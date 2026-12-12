# ADR 0095: Proefomgeving van de nieuwe stack naast de oude app

**Status:** geldig · **Besluit van:** Daniël (eigen subdomein, 2026-12-12) en de bouwer (uitwerking, ADR 0018) · **Vult aan:** ADR 0012 (strangler-brug), ADR 0021 (live na golf 3), ADR 0085 (instellingen overnemen)

## Aanleiding
Daniël wil de nieuwe app testen terwijl de oude app op apps01 live blijft. De overname (de eerste-start-keten met alle
`*:import-oud --auto`-stappen) moet daarbij op echte gegevens draaien, zodat de echte overstap geen verrassingen geeft.

## Besluit
- **Eigen stack `hub-proef`** naast de oude app, met een eigen PostgreSQL-container (`DB_MODE=proef`, `ops/compose.proef.yaml`).
  De productiedatabase wordt alleen gelezen (`pg_dump` van het oude schema), nooit beschreven.
- **Eigen subdomein** `aquatech-proef.<domein>` achter Cloudflare Access (één niveau, zodat het gratis certificaat past).
  De tunnel wijst naar `hub-proef-web:8080`; de webservice hangt daarvoor in het tunnelnetwerk met alias `hub-proef-web`.
  Geen proefservice heet ooit `aquatech`, `postgres` of een andere productienaam in dat netwerk.
- **Verversen** (`ops/servertaken/0003-proef-verversen.sh`): stopt de proef, wist zijn database, zet een verse kopie
  terug, haalt alle koppelingsgeheimen eruit (Mollie, Visma, DPD, Drive, captcha, WooCommerce, mail) en sessies, en
  start de stack opnieuw, zodat de eerste-start-keten de overname opnieuw doet. Starten kan vanuit de oude app
  (Beheer > Systeem > Updates, knop *Proefomgeving verversen*: aanvraagbestand + systemd-pad, zelfde patroon als de
  hersteltest) of met de servertaak `--installeren` (eenmalig, oude servertaak `025`).
- **Niets naar buiten**: `MAIL_ALWAYS_TO` (config `mail.to`) stuurt elke mail naar één vangadres (het afzenderadres van de
  organisatie) en haalt cc/bcc weg; uitgang via een kleinere lijst (`egress.proef.conf`: geen DPD live, geen Visma);
  `oudeapp` (de oude app voor de nog niet omgezette paden en de webshop in API-stand) heeft geen internet.
- **Geheugen**: alle proefcontainers hebben een `mem_limit` (samen hoogstens ~2,2 GB, in de praktijk minder). Verversen
  start de proef alleen als er na het stoppen nog minstens 1800 MB vrij is (`PROEF_MIN_FREE_MB`); anders blijft hij uit.
  De bijwerk-timer start een gestopte proef nooit.
- **Inloggen**: het script drukt per actieve beheerder een eenmalige wachtwoordlink af (`gebruikers:wachtwoordlink`).

## Gevolgen
- Voor de echte overstap: de rol `app_migrate` moet het oude schema kunnen lezen ondanks RLS (in de proef `BYPASSRLS`);
  opgenomen in `docs/omzetting/cutover.md`.
- Nieuwe images moeten in GHCR staan (`aquatech-app`, `aquatech-web`): aparte workflow-PR, die merget Daniël.
- `MAIL_ALWAYS_TO` staat nooit in `hub-prod`.
- **Overstap op apps01** (Daniël 2026-12-12: productie nog niet in gebruik, niet wachten op de VPS): `ops/servertaken/0004-overstap.sh`
  zet `hub-prod` naast de oude app op de bestaande PostgreSQL (schema `hub`), met back-up vooraf (`pg-backup.sh`
  dumpt nu ook `hub`), leesrecht + `BYPASSRLS` voor `app_migrate` op het oude schema en de oude webshop op de nieuwe
  API. De oude app blijft als terugval staan (`--terugval`). Servertaak 026 komt pas in de lijst als Daniël
  "overstappen" zegt.
