# ADR 0018: Werkwijze tijdens de omzetting

**Status:** geldig · **Besluit van:** Daniël, 2026-12-12

## Besluit
- **Grote PR's mogen** als dat sneller is. Dit wijkt voor de omzetting af van de regel "kleine PR's".
- **Drie omzetthreads tegelijk:** één kernthread (migraties, routes-register, providers, config, workflows en router) en twee domeinthreads. Gewone meldingen lopen daarnaast door.
- **Migratienummers** worden vooraf per domein uitgedeeld.
- **Vóór het eerste scherm** staan er: de componenten, de API-contracten en de e2e-gebruikers per rol.
- **Stand:** één standbestand per PR in `docs/stand/`. Geen gedeeld STAND-bestand; dat voorkomt mergeconflicten.
- **CI** wordt overgeslagen bij alleen documentwijzigingen.
- **Keuzes die op de eigenaar wachten:** de bouwer kiest de adviesoptie, legt die vast in een ADR en werkt door.
- **Wel wachten op de eigenaar:** onomkeerbare stappen (productiedata, cutover, oude code verwijderen, repo-instellingen) en workflow-PR's.
- **Visueel werk:** eerst een mockup met 3 opties.
- **Reviews:** de Claude code review en security review blijven verplicht vóór een merge.

## Reden
De omzetting is veel werk van dezelfde soort. Wachten op een antwoord of op een andere thread kost meer dan een keuze die later herzien kan worden. De kernbestanden bij één thread houden voorkomt conflicten tussen threads.

## Gevolg
- Een keuze van de bouwer is terug te vinden in een ADR en kan door de eigenaar worden herzien.
- Een domeinthread raakt geen kernbestanden aan; hij vraagt de kernthread.
- Voor werk aan `hub/` blijft de bestaande werkwijze gelden (`docs/WERKWIJZE.md`, `AGENTS.md`).
