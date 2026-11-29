---
titel: Eén route per offerte: werkorder of bestelling, niet beide
---

## Nieuws
- Een offerte met een werkorder of aanbetalingsfactuur kun je niet meer omzetten naar een bestelling; zo reserveert en factureert niets dubbel. [offertes]
- Terug van Akkoord naar een andere status kan niet meer zolang er een werkorder of aanbetalingsfactuur aan de offerte hangt. [offertes]
- Akkoord kiezen in de offerte vraagt eerst een bevestiging, want er gaat direct een werkorder en bij een aanbetaling een factuur uit. [offertes]

## Changelog
- FU-07, FU-08, FU-10: `POST /api/quotes/:id/convert` geeft 409 `has_work_order` of `has_deposit`; `PUT /api/quotes/:id` geeft 409 `status_locked` bij terug van Akkoord met werkorder of aanbetaling; een al omgezette offerte krijgt geen automatische werkorder; bevestigingsvraag bij Akkoord in de editor.
