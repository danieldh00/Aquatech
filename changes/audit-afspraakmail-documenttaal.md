---
titel: Afspraakmail in de documenttaal van de klant
---

## Nieuws

- De afspraakmail aan een klant met documenttaal Engels krijgt nu een Engelse knoptekst, en een Engels standaardonderwerp als het onderwerp leeg is (via de API). De voorgestelde tekst in het verstuurvenster blijft voorlopig Nederlands en kun je zelf aanpassen. [werkorders]

## Changelog

- `POST /api/workorders/:id/send` neemt de knoptekst en het standaardonderwerp (alleen als er geen onderwerp wordt meegestuurd) uit `DocText` (`appointment.subject`, `appointment.button`) in de documenttaal van de gekoppelde klant (audit 1.47.8, FU-29). De voorinvulling in het verstuurvenster (`werkorders/appointment.js`), de openbare afspraakpagina en het klantportaal blijven nog Nederlands.
