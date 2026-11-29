---
description: Proactieve structurele doorlichting (typecontrole, architectuur, data, tests, CI, beveiliging, beheer). Alleen lezen, levert een Excel in doorlichting/.
---

# Structuurcheck

Doel: structurele engineeringhiaten zelf signaleren voordat de gebruiker ernaar vraagt. Antwoord in het Nederlands, kort en zakelijk.

## Wanneer
- Op verzoek (`/structuurcheck`) en bij elke grote mijlpaal (release met migraties, nieuwe module, vóór go-live).
- Ongevraagd aankaarten zodra het project duidelijk groeit (veel bronbestanden, bestanden boven ~1500 regels, nieuwe migraties, meerdere tenants, go-live in zicht).

## Werkwijze
1. Alleen lezen, geen code wijzigen.
2. Controleer per onderwerp in de code wat er al is:
   - Typecontrole: TypeScript, of JSDoc + `// @ts-check` + `tsc --noEmit` in CI.
   - Architectuur: modulegrenzen, te grote bestanden, duplicatie.
   - Data: migraties, constraints/FK's, tenantisolatie/RLS, indexen.
   - Tests: unit, integratie, e2e, dekking van kritieke flows.
   - CI-poorten: lint, typecheck, CodeQL, dependency-audit, verplichte reviews.
   - Beveiliging: secrets, secret scanning, authenticatie/autorisatie, invoervalidatie.
   - Beheer: logging, foutregistratie, monitoring, back-up met hersteltest, deploy en rollback.
   - Dependencies: Renovate/Dependabot, verouderde pakketten.
   - Documentatie: README, architectuurnotities, runbooks.
3. Volg de beslisladder en de besluiten in `CLAUDE.md`: moet het bestaan, bestaat het al, kan de standaardbibliotheek of het platform het, kan een bestaande dependency het? Pas dan iets nieuws. Geen herschrijvingen of frameworkwissels als een stapsgewijze aanpak volstaat. Stel afgewezen keuzes (bijv. Vue, staging, SQLite) niet opnieuw voor.

## Oplevering
- Excel (`.xlsx`, nooit CSV) in de map `doorlichting/` van de projectbestanden (`/mnt/project-files/doorlichting/`, nooit in de repo) met per punt: naam, huidige situatie, risico, advies, inspanning (S/M/L), prioriteit, vóór go-live ja/nee.
- In de chat: top 5 met per punt één zin, en de vraag welke opgepakt moeten worden.
