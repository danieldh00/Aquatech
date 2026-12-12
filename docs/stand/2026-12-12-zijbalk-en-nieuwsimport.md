# Stand 2026-12-12: zijbalk met subkopjes, nieuwsbadge en import van Nieuws (golf 1)

## Wat er staat
- **Inklapbare subkopjes in de zijbalk.** Een menuregel kan een `section` hebben (`src/navigation.ts`); regels met hetzelfde subkopje staan onder één inklapbaar kopje (`<details>`, geen script). Het kopje met de open pagina staat open, de andere zijn dicht. Beheer is ingedeeld in *Organisatie & gebruikers* en *Instellingen*; Artikelen krijgt zo straks *Voorraad*, *Inhoud* en *Beheer*.
- **Badge bij Nieuws.** `/api/me` geeft `news_unread` (berichten sinds het vorige bezoek, 0 als de module Nieuws uit staat; twee kleine queries). De zijbalk toont het aantal naast *Nieuws*; na het openen van Nieuws verdwijnt het zonder nieuw verzoek.
- **Import van Nieuws.** `php artisan import:nieuws --droog` telt, zonder `--droog` schrijft hij. Berichten houden hun oude uuid (een tweede run werkt bij, geen dubbele rijen), schrijvers en het moment "gezien" (`newsSeenAt`) worden op e-mailadres aan nieuwe accounts gekoppeld; zonder account blijft alleen de naam. Te lange titels (120) en teksten (4000) worden ingekort en geteld. Alleen de hoofdorganisatie, of `--organisatie=<slug>`.
- **Basis voor alle imports:** `App\Support\Legacy\LegacySchema` leest het schema van de oude app (`LEGACY_DB_SCHEMA`, standaard `aquatech`) op dezelfde database. Een domein krijgt een eigen `import:<domein>`-opdracht volgens dit voorbeeld.
- **Kleinere hoofdbundel:** de build zet de Options API en de devtools-haken van Vue uit (`vite.config.ts`), want elk onderdeel gebruikt `<script setup>`. Dat scheelt 1,8 KB gzip; de hoofdbundel staat nu op 48,4 KB.

## Wat nog niet
- De import van gebruikers en rollen (Team): tot die er is, koppelt de nieuwsimport alleen schrijvers en bezoeken van accounts die al in de nieuwe stack bestaan. Draai bij de cutover eerst de gebruikersimport, dan `import:nieuws`.
- Onthouden welke subkopjes iemand zelf open of dicht heeft gezet.

## Handwerk voor de eigenaar
- Geen. Bij de cutover heeft de import leesrechten op het schema `aquatech` nodig; dat regelt de cutover-servertaak.

## Basismeting eerste lading (eenmalig, ADR 0014)
4G (150 ms RTT, 9/1,5 Mbit/s), CPU 4x, lege cache, mediaan van 5 runs, desktop 1440 en mobiel 375; oud tegen echte server, nieuw met nagebootste API (150 ms per verzoek). Excel in de projectbestanden: `laravel-vue-omzetting/basismeting-eerste-lading-2026-12-12.xlsx`.

| Scherm | Oud: kop / klaar | Nieuw: kop / klaar |
|---|---|---|
| Overzicht (desktop) | 0,47 s / 1,23 s | 1,14 s / 1,14 s |
| Nieuws (desktop) | 0,61 s / 1,73 s | 1,18 s / 1,23 s |
| Overzicht (mobiel) | 0,49 s / 1,35 s | 1,24 s / 1,24 s |
| Nieuws (mobiel) | 0,63 s / 1,86 s | 1,20 s / 1,27 s |

- Het hele scherm staat in de nieuwe stack eerder klaar (0,7-0,9x oud). De kop van het scherm komt later (1,9-2,5x): oud heeft hem als vaste HTML. De kopbalk (app-schil) staat in beide na ~0,45 s.
- Twee verbeteringen uit de meting, in deze PR: de basisonderdelen gaan als één chunk mee (was 26 losse bestanden die op elkaar wachtten, `vite.config.ts`), en de schermdata start direct vanuit de hoofdbundel (`data` in `src/router/screens.ts`, `api.prefetch`): Nieuws ging van 1,75 s naar 1,18 s tot de kop.
- Nieuwe schermen: geef in `screens.ts` de vaste GET-paden van de eerste data mee in `data`.
