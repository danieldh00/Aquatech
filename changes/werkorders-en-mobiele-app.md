---
titel: Werkorders, planning en mobiele app verbeterd
---

## Nieuws
- [gegevens.nacalculatie] Resultaat per project toont de marge per eigen uur. Kies bovenaan bij "Eigen uren van" van wie de uren zijn. De kolom staat ook in de Excel.
- [werkorders.inzien] Is de werkorder van een bestelling of offerte geannuleerd, dan kun je een nieuwe maken.
- [verkooporders.inzien] Een bestelling die via een werkorder loopt heeft geen knop "Zending maken" meer.
- [werkorders.inzien] Wat je op een werkorder hebt ingevuld blijft staan als je een afspraak mailt, uren boekt of materiaal ververst. Een fout bij uren boeken zie je nu ook op het tabblad Uren.
- [planning.inzien] Planning: slepen naar "Geen tijd" plant de dag zonder tijd. Snel bladeren toont altijd de juiste week.
- [facturen.inzien] De factuur van een werkorder rekent materiaal dat via de bestelling is geleverd niet dubbel. Een vaste korting gaat niet meer van goedgekeurd meerwerk af.
- [mobiel.app] Mobiele app: uren, materiaal en foto's worden bij slecht bereik niet meer dubbel geboekt, en je getypte tekst blijft staan.
- [mobiel.app] Mobiele app: is je sessie verlopen, dan kom je na het inloggen terug op hetzelfde scherm. Na uitloggen krijg je op die telefoon geen meldingen meer.

## Changelog
- Work orders: one live work order per order and quote ignores cancelled ones (migration 0664), no sales shipment while the order is `werkorder` (422), an order with a shipment keeps its material (Melding: TAK-0404).
- Resultaat per project: own hours and margin per own hour per row, project and total, in the Excel too; `PUT /api/workorders-results/owner` stores whose hours (Melding: TAK-0403).
- Work order invoice and nacalculatie: material delivered by the sales order not billed twice, fixed discount as lines per VAT rate next to Meerwerk, credited deposit does not zero the revenue; purge clears mail addresses; typed input survives every action on the page; planning ignores late answers (Melding: TAK-0390).
- Mobile app: idempotency keys for hours, material and photos, sign-in after an expired session, recovery from a missing release file, push stops at sign-out, late answers ignored in planning and quote (Melding: TAK-0393).
