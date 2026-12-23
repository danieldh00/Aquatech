---
titel: Offertes, facturen en mails per soort (Handel en Installatie)
bump: minor
---

## Nieuws
- [beheer] Beheer > Documentopmaak heeft een schakelaar Handel | Installatie: per soort een eigen logo, kleuren, voettekst en blok "Bedrijf" (naam, website, e-mail, telefoon, adres, IBAN). Offerte, online offerte, orderbevestiging, factuur en mails kiezen vanzelf de juiste.
- [offertes.inzien] Offertes > Instellingen: per soort een PDF met algemene voorwaarden. Die gaat mee met elke offertemail en staat als link bij het akkoord. De versie waarmee de klant akkoord ging, zie je op de offerte, de bestelling en de werkorder.
- [offertes.inzien, facturen.inzien, beheer] Offertemail, factuurmail en betalingsherinneringen hebben een eigen tekst voor Installatie. Laat je die leeg, dan geldt de tekst van Handel.
- [beheer] Beheer > Mail-opmaak > Mailteksten: ook offerte-opvolging, bevestiging na akkoord, afspraak (Nederlands, Engels) en inkooporder (Nederlands, Engels, Duits) zijn nu aan te passen.
- [facturen.inzien] Een lege omschrijving op een factuurregel geeft een leesbare melding.
- [verkooporders.inzien] Nieuwe bestelling toont nog maar één regel over de betaling.

## Changelog
- Layout and company block per kind of sale (`documentLayoutInstallation`, `DocumentKind::find`, `ForSalesKind`), used by quote, invoice, order confirmation and appointment (ADR 0175, TAK-0405).
- General terms per kind with versions (`quote_terms_files`, migration 0666), attached to the quote mail and kept with the acceptance (TAK-0400).
- Mail templates with versions per kind and per language; quote follow-up, acceptance, appointment and purchase order texts are editable (TAK-0406, TAK-0408).
- Readable field names for invoice lines, one payment line on a new sales order, and the log line of a partly credited return names the right codes.
