# Incidentdraaiboek (H-13)

Doel: een storing buiten kantooruren of tijdens vakantie heeft een vaste volgorde en kan door een tweede persoon worden opgepakt. Vul de gemarkeerde plaatsen in en bewaar de uitgeprinte versie in de wachtwoordkluis.

## Ernstniveaus
| Niveau | Voorbeeld | Reactie |
|---|---|---|
| 1 Kritiek | shop of app onbereikbaar, betaalstoring, vermoeden van lek | direct, ook 's nachts |
| 2 Hoog | mail of Visma stuk, update blijft hangen | zelfde dag |
| 3 Laag | losse fout, trage pagina | gewone werkdag |

## Eerste controles (in deze volgorde)
1. **Beheer > Systeem > Bewaking:** wat staat open? Elke melding noemt de oorzaak.
2. **Beheer > Systeem > Updates:** loopt er een uitrol, staat de onderhoudsmodus aan (`maintenance.json`, maximaal 30 minuten), is `.failed-version` gevuld?
3. **Logboek** (Beheer > Systeem > Logboeken) op de foutcode uit de melding.
4. **Cloudflare:** tunnel `apps01` gezond? **Proxmox:** VM `apps01` draait? **Mollie:** dashboard en webhooks.
5. Niet opgelost: terugdraaien via de updater (servertaak 0002 rolt zelf terug; een update met een mislukte migratie-proefdraai start niet eens) of herstel na verlies van de server: nieuwe stack via `docs/noodherstel-nieuwe-stack.md`, oude app via `deploy/apps01/README.md` (*Noodherstel na verlies van apps01*).

## Nieuwe stack (live sinds 2026-12-14)
Dit draaiboek geldt voor de nieuwe stack (`ops/`, containers `web`, `app`, `queue`, `scheduler`, `ssr`, `migrate`, database). Aanvullend, in deze volgorde:
1. **Gezondheid:** `/up` (Laravel) en `/fpm-ping` (php-fpm) via de web-container; Beheer > Systeem > Bewaking toont ook de wachtrij (`failed_jobs`, oudste wachtende taak) en de planner.
2. **Containers:** staat er een herstartende `app`, `queue` of `scheduler` op apps01 (`ops/compose.yaml`)? Zijn log geeft de oorzaak; maak van een herstelstap altijd een servertaak, geen los commando.
3. **Mislukte update:** `ops/servertaken/0002-stack-bijwerken.sh` rolt zelf terug; een mislukte migratie-proefrun voorkomt de uitrol. Daarna: onderhoudsmodus uit en versie vastgelegd in de statusmap.
4. **Schijf vol:** servertaak 0010 (schijfruimte vrijmaken); updates weigeren onder de drempel (`require_disk`).
5. **Oude shop als terugval:** alleen bij een storing van de Vue/SSR-shop; zie `ops/docker/web/nginx.conf` (`@old_shop`) en `docs/hub-verwijderen-blokkades.md`.

## Wie heeft toegang (invullen)
| Systeem | Eerste persoon | Tweede persoon |
|---|---|---|
| GitHub (repo, Actions, secrets) | Daniël | ... |
| Cloudflare | Daniël | ... |
| Proxmox / apps01 | Daniël | ... |
| Mollie | Daniël | ... |
| Wachtwoordkluis | Daniël | ... |

Minstens één tweede persoon moet bij de kluis en bij Proxmox kunnen.

## Klantcommunicatie
Sjabloon (shop of portaal): *"Wij ondervinden een storing en werken aan herstel. Bestellingen die al betaald zijn blijven geldig. Verwachte oplossing: …. Meer informatie: …."* Zet het ook op de startpagina van de shop als de shop bereikbaar is.

## Datalek (AVG, 72 uur)
1. Leg vast: wat, sinds wanneer, welke gegevens, welke organisaties, welke maatregelen.
2. Meld binnen 72 uur na ontdekking bij de Autoriteit Persoonsgegevens als er een risico voor personen is.
3. Informeer de getroffen klanten (en bij tenants de verwerkingsverantwoordelijke) zonder onnodige vertraging als het risico hoog is.
4. Noteer het incident ook als geen melding nodig is; leg de afweging vast.
5. Bij een lek van de hoofdsleutel of van geheimen: `docs/sleutelbeleid.md`.

## Na afloop
Korte notitie: oorzaak, duur, wat was merkbaar, wat verandert er (nieuwe controle in Bewaking, test, taak).
