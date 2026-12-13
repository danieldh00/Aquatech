# Parity of the stock alert, payment reminder and account mails old vs new (2026-12-13)

The new stack sent these mails with its own short texts. Differences with the old app:
- stock alert (`weer_op_voorraad`): other wording, no "artikelnummer", link as a button instead of "Bekijk het artikel: <link>";
- payment reminder (`betalingsherinnering`, `betalingsherinnering_mislukt`): no amount, "houden :hours uur vast" instead of
  the moment in Amsterdam time, no wording for a released hold or a failed payment, no reply-to although the text says
  "Antwoord op deze mail", the name not cleaned of links (old `safeName`);
- account mails (`account_bevestigen`, `account_wachtwoord`): other subject ("Nieuw wachtwoord voor de webshop") and text;
- customer invitation (`account_uitnodiging`): customers got the staff mail "AquaTech Hub: stel je wachtwoord in".

Now `StockAlertText`, `OrderPaymentReminderText` and `AccountMailText` build them word for word as the old app.
Golden test: `scripts/omzetting/pariteit/winkelmails.mjs` runs the old mailer (and the one `composeFor` line of
`shop-accounts.js` `sendLink`) on 120 seeded cases; `tests/Unit/Pariteit/WinkelmailsTest.php` requires the same subject
and paragraphs.

Accepted differences: the company-name fallback is the profile default "AquaTech Service" (old: "ons bedrijf" when the
profile has no name); the stock alert link encodes `!'()*` (rawurlencode) where the old one did not, article codes
never contain them. The invitation link goes to the app page `wachtwoord-instellen` (old: the shop page); text and
validity (seven days, once) are the same.
