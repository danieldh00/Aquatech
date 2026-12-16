---
titel: Knop Beheer in de webshop voor wie in de app is ingelogd
---

## Nieuws
- [beheer] De knop Beheer staat weer in de webshop als je in de app bent ingelogd; een apart shopaccount is niet meer nodig.

## Changelog
Melding: terugval na de omzetting. De shop kende alleen de eigen shopsessie, niet de app-sessie van Laravel. Nieuw: `GET /api/shop/staff` (shopsleutel + sessiecookie van de app, geeft alleen `{ staff }`); de Node-shop vraagt dit alleen als de cookie `XSRF-TOKEN` van de app aanwezig is, stuurt de eigen shopcookies niet mee en onthoudt het antwoord 30 s (`accounts.appStaff`). De legacy-import van verpakkingen kapt codes niet meer af op 10 tekens (migratie 0168 maakte 40 mogelijk). Tests: `shop-api-mode`, `ShopAccountsTest`, `LegacyArticleImportTest`.
