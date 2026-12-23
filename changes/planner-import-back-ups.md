---
titel: Planner bewaart alles, artikelimport en back-ups veiliger
---

## Nieuws
- [plannen.inzien] Beregeningsplanner: je achtergrondtekening blijft bij het plan bewaard. Heeft iemand anders het plan intussen gewijzigd, dan vraagt de planner welke versie je wilt houden in plaats van die te overschrijven.
- [plannen.inzien] Beregeningsplanner: lukt opslaan niet, dan zie je dat meteen. Ongedaan maken wordt ook bewaard en een goedgekeurd plan bekijken trekt de goedkeuring niet meer in.
- [artikelen.inzien] Artikelen importeren: een samengesteld artikel houdt zijn prijs uit onderdelen en een nieuw artikel met een factor krijgt meteen een verkoopprijs.
- [artikelen.inzien] De export van artikelen en de tellijst bevatten elk artikel precies één keer, ook bij meer dan 500 artikelen.
- [artikelen.inzien] Bulk wijzigen toont vooraf dezelfde verkoopprijs als er wordt opgeslagen. Een onderdeel van een samengesteld product wordt niet meer ongemerkt gearchiveerd.
- [beheer] Een artikel terugzetten uit een back-up behoudt de inkoopverpakkingen. Terugzetten controleert eerst of er genoeg schijfruimte is en meldt eerlijk wat er daarna draait.
- [beheer] Bewaking controleert nu ook echt de schijf, de back-ups en het WAL-archief van de server.
- Een bestand tot 10 MB uploaden werkt weer. Is het te groot, dan staat dat er ook.

## Changelog
- Planner: background stored with the plan, `revision` per plan with 409 `plan_changed` (migration 0661), local copy never over a newer version, history per plan, head placement by simulation in the server kernel too, fittings in the pipe's own size (Melding: TAK-0384).
- Article import/export: price mode of composed products kept, export and count sheet ordered by code and id, first sale price for new articles on a factor, bulk preview equals the result, composed products guard archiving by price list and group, category merge counts installation time and shipping class, code conversion follows in open documents, wide or damaged Excel files refused with a message (Melding: TAK-0385).
- Backups: purchase packs in the article restore, no old customer link on a restored work order, quote lock under the row lock, Drive copy follows the real folder content, listing up to 200 pages (Melding: TAK-0386).
- Bewaking: scheduler reads the host status, WAL archive and weekly trial of the shared database server, cursor paging of the history (Melding: TAK-0386).
- Ops: servertaak 0002 finishes an update that was cut off, 0009 checks disk space and reports a failed rollback, point-in-time restore refuses a gap in the WAL, migration dry run can be stopped, queue gets 120 s to finish, upload limit 12 MB. Host task 043 and VPS task 009 (Melding: TAK-0386).
