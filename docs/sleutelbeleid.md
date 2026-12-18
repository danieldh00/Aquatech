# Sleutelbeleid hoofdsleutel (H-12, stap 1)

De hoofdsleutel (`AQUATECH_MASTER_KEY_FILE` → `AQUATECH_MASTER_KEY` → `/data/master-key`, op apps01 `secrets/master-key`, uid 1000, mode 400) versleutelt alle geheimen, foto's en app-back-ups (`vault.js`, per doel een afgeleide sleutel). **Zonder de sleutel zijn al die gegevens onleesbaar.**

## Waar liggen kopieën
| Plek | Doel | Wie |
|---|---|---|
| `secrets/master-key` op apps01 | gebruik door de app | alleen uid 1000 en root |
| Wachtwoordkluis | herstel na verlies van de server | Daniël en minstens één tweede, vertrouwde persoon (zie incidentdraaiboek) |
| `app_key` van de nieuwe stack (`/opt/aquatech-hub/hub-prod/secrets/app_key`) | Laravel versleutelt er opgeslagen geheimen en sessies mee; zonder deze sleutel zijn die na een noodherstel onleesbaar (`docs/noodherstel-nieuwe-stack.md`) | wachtwoordkluis, zelfde mensen als de hoofdsleutel |
| Nergens anders | niet in de repo, chat, `.env`, mail of Drive | |

De vingerafdruk (`GET /api/admin/backups` en Beheer > Back-ups) laat zien of een kopie dezelfde sleutel is. Vergelijk hem na elke wijziging met de kluis.

## Nieuwe stack: welke sleutels er zijn
| Sleutel | Waar | Wat gaat er mis bij verlies |
|---|---|---|
| `app_key` (Laravel) | `secrets/app_key` | opgeslagen geheimen en sessies onleesbaar; wachtwoordkluis |
| `db_app_password`, `db_migrate_password` | `secrets/` | alleen opnieuw instellen (nieuwe wachtwoorden in database en secrets, daarna herstart) |
| `legacy_master_key` | `secrets/legacy_master_key` | de oude, nog niet overgenomen versleutelde gegevens (`*:import-oud`) zijn dan onleesbaar; pas weg als de import klaar is (`docs/hub-verwijderen-blokkades.md`) |
| back-upsleutel (HMAC en versleuteling van dumps) | afgeleid van de hoofdsleutel | een dump zonder `.hmac` of met een andere sleutel wordt niet teruggezet |
`app_key` vervangen kan alleen met een herversleutelstap (nog niet gebouwd): behandel een lek als in de stappen hieronder.

## Regels
- De sleutel staat nooit in dezelfde back-up als de gegevens die hij beschermt. Back-ups op Google Drive zijn versleuteld; de sleutel niet.
- Een back-up van de datamap (`/data`) bevat `master-key` niet als de sleutel via `secrets/` komt; controleer dat bij elke nieuwe back-upmethode.
- Toegang tot de Proxmox-host, apps01 en de kluis alleen met tweestapsverificatie.

## Bij vermoeden van een lek
1. Stel vast wat gelekt is (kopie, datamap, laptop, back-up) en leg tijd en bron vast.
2. Behandel het als datalek: meldplicht binnen 72 uur, zie `docs/incidentdraaiboek.md`.
3. Zolang er geen herversleuteltool is (stap 2) kan de sleutel niet veilig worden vervangen. Maatregelen nu: alle externe geheimen vervangen (Mollie-sleutel, mailwachtwoord/Graph-secret, Visma-koppeling opnieuw verbinden, AI-sleutels, Google Drive opnieuw verbinden), wachtwoorden laten wijzigen, en de oude back-ups als blootgesteld beschouwen.
4. Test het terugzetten met de kopie uit de kluis (hersteltest of `db-local.sh restore-app` op een wegwerp-VM) minstens één keer per jaar.

## Stap 2 (nog niet gebouwd)
Sleutelversie als voorvoegsel in elk versleuteld veld en een commando `backup.js herversleutel` dat alles in één transactie overzet, getest met de hersteltest. Pas bouwen als de VPS-verhuizing gepland is of bij een echt lek.
