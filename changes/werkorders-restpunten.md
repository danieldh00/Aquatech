---
titel: Werkorders, nacalculatie en gastgegevens afgerond
---

## Nieuws
- [gegevens.nacalculatie] Voeg je zelf meerwerk toe nadat de werkorder al gefactureerd is, dan staat erbij "Nog niet op de factuur". Vul aantal en prijs in en klik op "Goedkeuren, op de factuur". Meer regels na elkaar komen op hetzelfde concept.
- [mobiel.app] Mobiele app: de planning van een dag toont geen werk meer dat op een eerdere dag al klaar was.
- [werkorders.inzien] De geplande uren op een werkorder staan altijd netjes afgerond.
- [mobiel.app] Mobiele app: lukt boeken op de werkbon niet, dan zie je de melding meteen.
- [gegevens.nacalculatie] Een offerte met een kortingsregel houdt "Definitief maken" van de nacalculatie niet meer tegen.
- [gegevens.nacalculatie] Resultaat per project laadt sneller bij veel werkorders.
- [beheer] Gastgegevens (AVG): ook de werkorder van een gastbestelling staat in de export en wordt gewist, op verzoek en na de bewaartermijn.
- [beheer] Een werkorder terugzetten uit een back-up: het materiaal hoort daarna bij de bestelling of bij de werkorder, nooit bij allebei.

## Changelog
- Nacalculatie: quote lines below zero are revenue, not a cost line (Melding: TAK-0422).
- Meerwerk approved after the invoice joins the open `meerwerk` draft (`InvoiceBook::addLines`) (Melding: TAK-0422).
- `GuestWorkOrderData` joins the guest access export, erasure and retention; a guest order with an open work order waits for the retention; erasing a work order clears the internal note and who signed (Melding: TAK-0422).
- `WorkOrderBook::reconcileRestored` after a record restore; the results read quotes, orders and material of all work orders with a fixed number of queries (Melding: TAK-0422).
- Mobile app: the planning places a work order on its own work days instead of moving every earlier one to the first day (Melding: TAK-0393).
- Mobile app: switching notifications on also clears the flag that would switch them on again after sign-in (Melding: TAK-0393).
