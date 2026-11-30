---
titel: Afspraakmail in de documenttaal van de klant
---

## Nieuws

- De afspraakmail aan een klant met documenttaal Engels heeft nu ook een Engels onderwerp en een Engelse knoptekst, zodat de keten offerte, afspraak en factuur niet halverwege van taal wisselt. [werkorders]

## Changelog

- `POST /api/workorders/:id/send` neemt het standaardonderwerp en de knoptekst uit `DocText` (`appointment.subject`, `appointment.button`) in de documenttaal van de gekoppelde klant (audit 1.47.8, FU-29). De openbare afspraakpagina en het klantportaal blijven nog Nederlands.
