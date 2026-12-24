---
titel: Vensters en archiveren werken weer zoals verwacht
---

## Nieuws
- [webshop.bewerken] Pagina bewerken: sluit je de vraag over een andere versie of het venster "Nieuwe pagina" met twee keer Escape, dan komt het daarna gewoon weer terug.
- Niet-opgeslagen wijzigingen: twee keer Escape op de vraag telt als "Blijven", en de vraag komt terug als je opnieuw weggaat.
- [offertes.bewerken] De vragen bij het wisselen van de soort offerte komen terug nadat je ze met twee keer Escape hebt gesloten.
- [artikelen.inzien] Een artikelgroep die al in het archief staat, verandert niet meer als je hem nog eens archiveert. Bij terugzetten komen de subartikelen weer mee.

## Changelog
Dialogs used with a fixed `open` now handle `update:open`, so the screen knows it when the browser closes them (second Escape in a row): conflict
question and new page in the live editor, unsaved changes, kind of a quote. Archiving (single and bulk) leaves an article that is already archived
alone; a second archive time on a group kept its sub-articles in the archive after a restore.
Melding: TAK-0459, TAK-0460.
