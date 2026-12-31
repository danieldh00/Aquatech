# Aanvragen
What visitors ask through the contact form of a site, kept in the Hub and handled by staff: status, handler, linked customer and an internal note. Melding: TAK-0620.
Where: backend/app/Domains/Inquiries/, frontend/src/views/aanvragen/, frontend/src/api/inquiries.ts
ADR: 0191 (form protection: 0121)

- Menu: Aanvragen > Aquatechshop and Aanvragen > Aquatechservice. The badge counts what waits for us: Nieuw and In behandeling (`inquiries_shop` and `inquiries_service` in `GET /api/me`).
- Source now: the contact form of the webshop (`ContactController`, `ShopContactFormController`). The aanvraag is stored first, the mail follows and may fail. The company site is not connected yet.
- Numbers: SH-1001 and up for Aquatechshop, AS-1001 and up for Aquatechservice. `inquiry_numbers` holds the last one, so the number of a deleted aanvraag never comes back.
- API: `GET /api/inquiries` (site, status `open` / `alles` / one status, kind, q, page), `GET` and `PUT /api/inquiries/{id}`. Rights `klanten.inzien` and `klanten.bewerken`; e-mail and phone need `gegevens.klantcontact`, also for searching on them.
- The first status change of a new aanvraag makes that person the handler, unless somebody is chosen.
- The note is sent together with the note as it was loaded; when a colleague changed it meanwhile the answer is 409 `note_changed`.
- A closed aanvraag is deleted after 12 months (daily command). Export and erasing: `InquiryPersonData` for a customer, `GuestInquiryData` for a guest.
- Not to be confused with Beheer > Aanvragen (`plan-requests`), the submitted drawings of the planner.
