# Auditpunten, docs en conventieregels (TAK-0192, TAK-0191, TAK-0193 deel 1)

## Wat er staat
- **TAK-0192** S-03 wachtwoord (eigen wachtwoord) bij Drive uitzetten/minder dagen bewaren/verbreken en bij minder weken bewaren (backend + velden in de schermen); S-08 een server-dump zonder `.hmac` wordt niet teruggezet (servertaak 0009, test erbij); F-03 aanbetalingsfactuur bruto en exact aftrekken; F-04 geen "Meerwerk" voor materiaal dat verkooporders al factureerden; F-07 Europe/Amsterdam voor geldigheid en werkordernummer; F-08 record-herstel van artikelen met oude nummers/leveranciers/verpakkingen en herberekening van reserveringen na terugzetten van een werkorder; F-01/F-02/F-06/F-09 migratie 0644 (sleutels + indexen); T-09 `pm.max_children` 6. Elk F-punt met een test (F-03, F-04, F-07, F-08).
- **TAK-0191** `docs/hub-verwijderen-blokkades.md`; nieuwe-stack secties in `postgres-versiewissel.md` en `schaalgrens.md`; `ARCHITECTUUR-NIEUW.md`, `ops/README.md`, incidentdraaiboek en sleutelbeleid bijgewerkt; root `CLAUDE.md` en `AGENTS.md` wijzen naar de live stack.
- **TAK-0193** (deel 1): conventietests met baseline: geen inline `validate` in nieuwe controllers, `DB::table` noemt de tenant, geen `$request->all()`, geen nieuwe index-keys in `v-for`. De baselines (53 / 10 / 1 / 57) mogen alleen korter.

## Wat nog niet
- **TAK-0192:** S-04 (AI-specs direct live, bewust: draft-stap volgt apart), S-05 (repo-secrets: lijst voor de eigenaar, geen code), S-06 (PDF's herbouwen: `PdfRebuild` heeft pakbonlimieten, openbaar staat standaard uit), T-10 (`*:import-oud` per migratiestart: hangt aan de blokkades).
- **TAK-0193:** FormRequest overal, ~30 `DB::table` terug naar Eloquent, AbortSignal bij route-wissel, composables, OfferteView/WerkorderView splitsen, design tokens, a11y-lint, e2e voor offerte/factuur/kassa. Overdracht in projectgeheugen.

## Keuzes van de bouwer
- F-03: de factuur zelf blijft kloppen door de aanbetaling bruto op te slaan; de aftrek op de eindfactuur zoekt de nettobasis (±3 cent) die precies hetzelfde brutobedrag geeft. Zonder korting op de offerte of met verkooporders; anders het oude gedrag.
- Sleutels in 0644: alleen facturen.quote_id, werkorders.plan_id, offertes.plan_id (`SET NULL`); wezen worden eerst opgeruimd; `DEFERRABLE`. Sleutels naar bestellingen/werkorders (facturen, reserveringen, voorraadmutaties) bewust NIET: de `*:import-oud`-opdrachten en testdata vullen die voordat de bovenliggende rij er is (CI liet dat zien). Vervolg: importvolgorde herzien, dan sleutels toevoegen.
- Conventietests met baseline in plaats van meteen alles omzetten (geen gedragswijziging).

## Handwerk voor de eigenaar
- Geen. Voor S-05: GitHub > Settings > Environments: omgeving `release` beperken tot `master` en de tokens daarheen verplaatsen (workflowwijziging, apart).
