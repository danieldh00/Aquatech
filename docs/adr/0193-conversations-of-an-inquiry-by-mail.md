# ADR 0193: Conversations of an aanvraag by mail

**Status:** accepted · **Date:** 2026-12-31 · **Extends:** ADR 0191 (aanvragen in the Hub), ADR 0047 (automatic Microsoft setup) · Melding: TAK-0626

## Context
An aanvraag stopped at the form: the answer went out from Outlook and the rest of the conversation was in somebody's mailbox. Staff want
to answer from the Hub and see everything that was said, per part of the company. Decided with the plan "one Hub" (Daniël 2026-12-31):
own work, no helpdesk service, and one shared mailbox per part.

## Decision
1. **Two shared mailboxes**, fixed in the code with the site they belong to (`Inquiry::SITES`): `aanvraag@aquatechshop.nl` and
   `aanvraag@aquatechservice.nl`. The mailbox decides the part.
2. **An app registration of its own** ("AquaTech Hub Aanvragen", tag `aquatech-hub-inquiries`). Exchange gives it reading and sending in
   those two mailboxes only (RBAC for Applications). It has no mail permission in Entra: that would open every mailbox. A script makes the
   mailboxes and the app; the Hub only makes a client secret for it. The app that sends all other mail still cannot read.
3. **Read, keep, move.** Every two minutes a round reads the oldest 25 mails of each inbox, keeps each one once (SHA-256 of the
   Message-ID) and moves it to the folder Geïmporteerd. What is in the inbox is therefore not in the Hub yet. A mail that fails stays
   there, does not hold up the others, and Bewaking reports it after half an hour.
4. **Which aanvraag:** the conversation of Microsoft, or else the number in the subject (`[AS-1001]`) when the sender wrote on that
   aanvraag before. A number alone is easy to guess. Anything else becomes a new aanvraag of the kind E-mail.
5. **A reply** is stored first and sent by a job: draft, id stored, filled in, sent. Trying again looks at the draft first, so one reply
   is one mail. It always goes to the address of the aanvraag, never to somebody else who wrote in the conversation.
6. **Text only.** The Hub keeps the new part of a mail as text and shows it as text. Files are encrypted and always a download with a
   neutral type; what is larger than 10 MB stays in the mailbox, with a line that says so.
7. **Only the real Hub.** A test server never connects, or the mail would be divided over two systems.

## Alternatives
- Subscriptions (webhooks) of Microsoft Graph: an address open to the internet and a renewal every few days, to gain two minutes.
- IMAP and SMTP: needs the same registration, and SMTP for applications is being switched off.
- The existing app for sending with more rights: then one leaked secret reads every mailbox.

## Consequences
- An answer somebody types in Outlook is not in the Hub; Outlook is the emergency route.
- The mailbox keeps its own copy in Geïmporteerd. Erasing a person or the twelve months of ADR 0191 only clean up the Hub: a retention
  policy on that folder is set in Exchange.
- The client secret ends after twelve months; Bewaking warns a month before.
