---
titel: Terugzetten waarschuwt voor niet nagespeelde migraties, uitbesteden kiest de aanvrager
---

## Nieuws

- Bij het uitbesteden van een open aanbod krijgt de aanvrager zelf de werkorder, ook als er in zijn organisatie meer accounts met dezelfde naam zijn. [werkorders]

## Changelog

- Migratie 109: `work_order_offers.responded_by_id` bewaart het account van de aanvrager; bevestigen (`approve`) zoekt de eigenaar eerst op dat id, daarna op naam en anders de oudste beheerder (audit 1.47.8, FU-34 deel 2).
- `restoreAll` (hersteltest Drive en noodherstel) logt een waarschuwing als de back-up een oudere schemaversie heeft en er gegevensmigraties zijn die voor de teruggezette rijen niet worden uitgevoerd (`dataMigrationsBetween`); het draaiboek in `deploy/apps01/README.md` zegt wat dan te doen (TE-07, eerste stap; volledig meemigreren blijft een open punt).
