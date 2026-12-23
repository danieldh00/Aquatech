# ADR 0175: Documents, terms and mails per kind of quote

Status: accepted (2026-12-23). Melding: TAK-0400, TAK-0405, TAK-0406, TAK-0408. Builds on ADR 0031 (document layout), 0070 (quotes),
0113 (mail layout) and 0172 (Handel and Installatie).

## Context
Handel and Installatie are sold under different names, with different general terms and a different tone. There was one document
layout, one set of company details and one text per mail, and the general terms were not sent along at all.

## Decision
1. **The kind decides, nobody picks a layout.** `DocumentKind::find()` reads the kind of a quote, order, work order or invoice in the
   database; a document without a quote follows the rule of ADR 0172 (work on site is Installatie, the rest Handel). A credit note
   follows its invoice.
2. **One layout setting per kind** (`documentLayout` = Handel, `documentLayoutInstallation`). Until Installatie is saved it looks like
   Handel, except for its name. The company block of a kind holds name, website, e-mail, phone, address and IBAN; an empty field is
   the general detail. The registration and VAT numbers are always the general ones: it is one company. With an own IBAN the BIC
   of the general account is dropped. Every place where a customer reads how to pay uses this account (invoice, QR code, reminders, order
   confirmation, order page). Changing it needs the right `facturen.volledig` and is in the audit log.
3. **A mail carries its kind** (`ForSalesKind`, internal header `X-Aquatech-Soort`). The Graph transport reads it, takes it off and
   wraps the mail in the look of that kind.
4. **The general terms are files with versions** (`quote_terms_files`, encrypted, never changed or deleted by an upload). The newest
   one per kind is current. The version of a quote (`QuoteBook::version`) includes the hash of its file, so a customer who was
   reading the old terms is asked to look again. The acceptance keeps id, version, name and moment; order and work order read it
   from the quote through the document chain, so it is stored once. An acceptance holds the lock of an upload, so the
   version that was checked is the one that is kept.
5. **An empty text of Installatie is the text of Handel.** This holds for the quote mail, follow-up, confirmation, invoice mail and
   reminders. A text that equals its default is not stored, so it keeps following; subject and body follow each on
   their own. An emptied text of Handel is the standard text.
6. **Every mail text has one place.** Texts that already had a screen (quote mail, invoice mail, reminders) stay there with a switch;
   the texts that were built in code moved to the mail template catalogue. A template with versions (kind or language) is shown as one
   mail with a switch.

## Consequences
- Notices to the company itself, packing slips, shipment mails, purchase documents and webshop mails keep the general details.
- An acceptance recorded by an employee stores no version of the terms: the customer did not tick anything.
- English quotes, follow-ups and invoices keep their built-in English text; appointment and purchase order mails have an own text per
  language.
- Without a file nothing about terms is printed or attached, and the send screen warns.
