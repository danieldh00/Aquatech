# Aanvragen
What visitors ask through the contact form of a site, kept in the Hub and handled by staff: status, handler, linked customer and an internal note. Melding: TAK-0620.
Where: backend/app/Domains/Inquiries/, frontend/src/views/aanvragen/, frontend/src/api/inquiries.ts
ADR: 0191, 0193 (form protection: 0121)

- Menu: Aanvragen > Aquatechshop and Aanvragen > Aquatechservice. The badge counts what waits for us: Nieuw and In behandeling (`inquiries_shop` and `inquiries_service` in `GET /api/me`).
- Source now: the contact form of the webshop (`ContactController`, `ShopContactFormController`). The aanvraag is stored first, the mail follows and may fail. Not sent by mail from here: what another site passes on.
- Other sites (Melding: TAK-0622): `POST /api/site-inquiries/aquatechservice` or `/aquatechshop`, multipart or JSON, `Authorization: Bearer <token>`: `key` (unique per site, max 64), `kind`, `name`, `email`, `message`, optional `phone`, `address`, `reference`, `sent_at`, `photo` (JPEG, PNG, WebP, GIF or HEIC up to 10 MB; anything else is left out and the message still arrives). 201 with `number`, 200 for a key that arrived before, 401, 422 or 429. Tokens: Beheer > Koppelingen > Websites (`Sites/`, right `beheer`).
- The old WordPress shop (Melding: TAK-0623): `ops/wpshop/wordpress/aanvragen.php` passes on the contact form (kind `aanvraag`) and the form for a business account (kind `zakelijk`). Runbook: `docs/vps-wordpress-shop.md`, "Requests to the Hub".
- Photo: `inquiry_photos`, encrypted, `GET /api/inquiries/{id}/photo`; the type follows from the content, HEIC is a download.
- Conversation (Melding: TAK-0626, ADR 0193, `Mail/`): `inquiry_messages` and `inquiry_files` (encrypted). `POST /api/inquiries/{id}/replies` (`message`, `status` wacht_op_klant or afgehandeld) stores a reply and `SendInquiryReplyJob` sends it from the mailbox of the site; `POST .../replies/{message}/retry` for one that is stuck; `GET .../files/{file}` is always a download. `reply_blocked` says why replying is not possible.
- `ReadInquiryMailJob` reads both mailboxes every two minutes (long queue), matches on conversation or on number plus known sender, and moves the mail to Geïmporteerd. An answer opens a closed or waiting aanvraag again and sends a push notification (`aanvragen`) to the handler. An automatic mail changes nothing.
- Mailboxes: linked in Beheer > Koppelingen > Websites (`GET /api/admin/inquiry-mail`, `POST .../setup`, right `beheer`). Never on a test server. Check in Bewaking: `aanvraag-postvakken`.
- Numbers: SH-1001 and up for Aquatechshop, AS-1001 and up for Aquatechservice. `inquiry_numbers` holds the last one, so the number of a deleted aanvraag never comes back.
- API: `GET /api/inquiries` (site, status `open` / `alles` / one status, kind, q, page), `GET` and `PUT /api/inquiries/{id}`. Rights `klanten.inzien` and `klanten.bewerken`; e-mail and phone need `gegevens.klantcontact`, also for searching on them.
- The first status change of a new aanvraag makes that person the handler, unless somebody is chosen.
- The note is sent together with the note as it was loaded; when a colleague changed it meanwhile the answer is 409 `note_changed`.
- A closed aanvraag is deleted after 12 months (daily command). Export and erasing: `InquiryPersonData` for a customer, `GuestInquiryData` for a guest.
- Not to be confused with Beheer > Aanvragen (`plan-requests`), the submitted drawings of the planner.
