# Stand 2026-12-17: Mijn profiel in de webshop (Melding: TAK-0172)
- New page `/account/profiel/` (+ `/account/profiel/e-mail/` for the confirmation link), only in the new stack, no switch: the old storefront never had it (customers used the app profile, closed by TAK-0170).
- Forms: name/phone, e-mail (current password, signed link to the new address, notice to the old), password (current password, other shop sessions end).
- Tests: 12 Laravel feature tests (ShopProfilePageTest), Vue render tests (profile-page.test.ts), account equality test extended with the customer button.
- Not done: no pixel gate (new page, no old counterpart; uses only the shared account classes). Staff keep `/app/profiel/`.
