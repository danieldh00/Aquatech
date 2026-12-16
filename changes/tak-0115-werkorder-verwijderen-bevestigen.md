---
titel: Werkorder met uren verwijderen vraagt om het nummer
---

## Nieuws
- [planning] Een werkorder met geboekte uren of materiaal verwijderen vraagt nu eerst om het werkordernummer te typen.

## Changelog
`DELETE /api/workorders/{id}` answers 409 `confirm_required` when hours or material are booked and `?confirm=<number>` does not match; the work order screen asks for the number. Melding: TAK-0115.
