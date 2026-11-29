---
titel: Werkorder met uren, materiaal of factuur verwijderen vraagt bevestiging
---

## Nieuws
- Een werkorder met uren, materiaal, factuur of de status Gereed verwijder je alleen nog als planner of beheerder, door het werkordernummer te typen. [planning]

## Changelog
- FU-14: `DELETE /api/workorders/:id` weigert (403 zonder recht planning) of vraagt `confirm` met het werkordernummer (409 `confirm_required`) als er uren, materiaal, een factuur of de status Gereed is.
