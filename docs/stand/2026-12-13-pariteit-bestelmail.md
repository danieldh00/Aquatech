# Parity of the webshop order confirmation old vs new (2026-12-13)

With the shop on the new API (`orderMail: null` in hub/server.js), the confirmation is sent by the new stack only. It
had its own short text and missed parts the old shop sent:
- the legal withdrawal paragraph (14 days, how to withdraw), always at the bottom of the old mail;
- the article code per line, business totals excl. VAT with VAT per rate (or "btw verlegd" with the VAT number),
  shipping method and price, delivery and billing address, the customer's note;
- the notice "Nieuwe webshopbestelling" to the company address;
- reply-to the company address.

Now `OrderConfirmationText` builds both mails word for word as the old `web-orders-mail.js` `sendPlaced`
(mail types `order_betaald`/`order_rekening`). Golden test: `scripts/omzetting/pariteit/bestelmail.mjs` runs the old
mailer on 80 seeded orders; `tests/Unit/Pariteit/BestelmailTest.php` requires the same subject and paragraphs.

Open (build thread): the delivery-time sentence (`{levertijd}`, old `DeliveryTimes.etaSentence`) and the line
"Aan de klant doorgegeven: ..." in the company notice. The new stack does not keep the expected delivery time on the
order (old `data.shipping.eta`); that needs a column and the ETA at placing.
Old per-type text overrides from Beheer > Mail-opmaak stay in the archive (LegacySettingsMap decision), so the
defaults are what customers get.
