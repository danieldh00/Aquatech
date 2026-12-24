# Huisstijl: kleuren en documentopmaak
Admins set the colour theme of the app and shop, and the logo, header, footer, font and colours of all PDFs, with a sample.
In the menu: Beheer > Organisatie & gebruikers > Huisstijl, tabs Kleuren and Documentopmaak (Melding: TAK-0471).
Where: frontend/src/views/DocumentopmaakView.vue, frontend/src/views/KleurenView.vue, backend/app/Domains/Settings/DocumentLayout.php, backend/app/Domains/Settings/Theme.php, backend/app/Domains/Settings/DocumentSamplePdf.php
ADR: 0031, 0175
Per kind of sale (TAK-0405): the switch Handel | Installatie on Documentopmaak holds a layout and a block "Bedrijf" (name, website, e-mail, phone, address, IBAN; empty = the general details) per kind. Quote PDF, online quote, quote mail, order confirmation, appointment and invoice pick it by themselves (`Quotes/DocumentKind`, `CompanyProfile::get($kind)`, `DocumentFrames::make($title, $kind)`). Another IBAN per kind also needs the right `facturen.volledig`, like the payment details of the invoices, and is in the audit log with its last four characters. Without an own layout Installatie looks like Handel. Purchase documents and packing slips keep the general details.
