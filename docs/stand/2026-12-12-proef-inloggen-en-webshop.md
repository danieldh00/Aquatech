# Stand 2026-12-12: inloggen en lege webshop op de proefomgeving

- Wat er staat:
  - Inloggen bleef hangen na een geldige 2FA-code. Oorzaak: `Referrer-Policy: no-referrer` op de SPA. Sanctum herkent een API-aanroep als die van de SPA (sessiecookie) alleen aan `Referer` of `Origin`, en een GET binnen dezelfde site stuurt geen `Origin`. Elke GET gaf daardoor 401 terwijl de sessie wel ingelogd was. Nu `same-origin` (eigen site krijgt de Referer, andere sites niets), in `spa-headers.conf` en `planner-headers.conf`; de smoketest eist `same-origin`.
  - Lege webshop: geen overname zette `shop_article_terms`, dus geen artikel stond gepubliceerd. `LegacyShopTermsImport` neemt per oud artikel over: in de webshop (niet gearchiveerd, en artikelgroep of "in webshop" met verkoopprijs), tijdelijke prijsaanpassing en groothandelsvoorwaarden. Draait in `webshop:import-oud --auto` zodra de artikelen er zijn, één keer (`shopTermsImport`), los van de bestellingen.
- Wat nog niet: een e2e-test tegen de echte API (zonder nep-API) die na inloggen een GET doet; die had dit gevangen.
- Keuzes van de bouwer: Referrer-Policy `same-origin` in plaats van per aanroep een `referrerPolicy` in de API-client (één plek, geldt ook voor nieuwe schermen). Ongeldige oude prijsaanpassing of staffel valt weg (gewone prijs geldt) en wordt geteld.
- Handwerk voor de eigenaar: geen. De proef haalt de nieuwe images binnen een kwartier zelf op; de start neemt de webshopvoorwaarden mee.
