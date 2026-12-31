# ADR 0191: Requests from the contact forms are kept in the Hub

Status: accepted (2026-12-31), replaces ADR 0124 on one point: the message is no longer only in the mail. First step of the plan in which
the Hub is the one administration for the webshop and the company site. Melding: TAK-0620.

## Context
The contact form of the webshop only sent a mail (ADR 0124). Nobody could see who handles a question, what is still open, or that a
customer asked something before. When mail was not set up, the form refused the message. The company site will send its requests to the
Hub too, and staff must be able to tell the two apart.

## Decision
1. An aanvraag is a record of its own (`inquiries`, domain `app/Domains/Inquiries/`), not an order, quote or melding. Those are made
   from it by hand when needed.
2. Each aanvraag belongs to one site: `aquatechshop` (numbers SH-1001 and up) or `aquatechservice` (AS-1001 and up). The number says
   where it came from, also on the phone.
3. The form first keeps the aanvraag and then queues the mail. Without mail settings the message is kept and the visitor gets the normal
   confirmation; the mail is a notice, no longer the only copy.
4. A customer with the same e-mail address is linked at once. Staff can link another one or none.
5. Statuses: Nieuw, In behandeling, Wacht op klant, Afgehandeld. Whoever takes a new one further becomes its handler.
6. Rights: `klanten.inzien` to read and `klanten.bewerken` to handle. E-mail address and phone follow `gegevens.klantcontact`. No module
   switch: a form that is kept nowhere is never wanted.
7. A closed aanvraag is deleted 12 months after it was closed. Export and erasing of a customer's data cover aanvragen, also those of
   somebody without a customer card.
8. In the menu it is a heading of its own with one entry per site, not a part of Verkoop.

## Not chosen
- Reuse of Meldingen: that is for faults in an installation, with other statuses and an own form.
- An external ticket system: the owner wants this built in, with as few other parties as possible.
- One list with a filter for the site: staff work for one of the two, so the list is sorted beforehand.

## Consequences
- Replying from the Hub is not there yet; staff mail or call through the link on the aanvraag. Conversations come in a later part.
- The list of Aquatechservice stays empty until the company site is connected.
- The protection of the form (ADR 0121) is unchanged; a refused message is not kept.
