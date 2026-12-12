# 0048 Shopaccounts, bestelmails en gastlimieten op de webshop-API

Datum: 2026-12-12 · Status: aangenomen · Vult aan: ADR 0045, ADR 0046, ADR 0022, ADR 0047

## Context
De webshop blijft server-rendered (Node, ADR 0015) en moet op de nieuwe API gaan draaien. Daarvoor ontbraken de klantaccounts (inloggen, registreren, wachtwoord vergeten, e-mailbevestiging), de bevestigingsmail bij een bestelling en de limieten voor gastbestellingen die de oude shop had. Een klant is in de nieuwe stack een `Customer` met `user_id` (ADR 0022).

## Besluit
- **Shopsessie.** De Node-shop praat server-naar-server met de shopsleutel (`shp_`). Na inloggen krijgt de shop een eigen sessietoken `sps_…` (tabel `shop_sessions`, alleen SHA-256, 30 dagen zonder gebruik, hoogstens 90 dagen). De shop bewaart het in zijn eigen cookie en stuurt het mee als kop `X-Shop-Session`. Routes: `POST /api/shop/account/login|register|password/forgot|password/reset|email/verify`, en met sessie `GET /api/shop/account`, `POST …/logout`, `GET …/orders`.
- **Klant bepaald door de sessie.** Stuurt de shop een sessie mee bij bestellen of bij het openen van een bestelling, dan komt de klant uit de sessie en nooit uit de invoer (`customer_id` in body of query telt dan niet). Een ongeldige sessie is 401 `shop_session_required`.
- **Registreren** maakt in één transactie een account met rol `klant` en een `Customer`. Bedrijfsgegevens zijn een aanvraag (`business_requested_at`): de klantgroep blijft particulier tot een medewerker hem goedkeurt. Wachtwoord minstens 12 tekens en niet gelekt.
- **E-mailbevestiging** is verplicht zodra de mail werkt (ADR 0047) én het webadres van de shop (`shopPublicUrl`) staat; anders logt registreren meteen in, zoals de oude shop (besluit eigenaar 2026-11-30). De link `<shop>e-mail-bevestigen/?id&exp&sig` is een HMAC over account, adres en vervaltijd (7 dagen); een nieuw adres maakt oude links ongeldig. Inloggen zonder bevestiging geeft 403 `email_unverified` en stuurt (hoogstens 5 per uur) een nieuwe link.
- **Wachtwoord vergeten** gebruikt de broker `users` (60 minuten) met een link naar `<shop>wachtwoord-herstellen/`. Alleen voor klantaccounts: medewerkers herstellen in de app (met 2FA). Het antwoord is altijd hetzelfde, ook voor een onbekend adres. Een nieuw wachtwoord beëindigt alle shopsessies en telt als bevestigd adres.
- **Limieten.** Per bezoeker (kop `X-Shop-Visitor`, ADR 0046): registreren 5 per uur, herstellen en bevestigen 10 per uur. Per adres: 10 mislukte inlogpogingen per 15 minuten, 5 herstelmails per uur. Accounts met 2FA (medewerkers) kunnen niet in de shop inloggen (403 `two_factor`).
- **Captcha blijft in de Node-shop.** De shop toont en controleert de captcha zoals nu; de API dwingt de limieten per adres en per bezoeker af. Zo hoeft de geheime captchasleutel niet in twee apps.
- **Gastlimieten** bij bestellen: hoogstens 3 gastbestellingen per e-mailadres per uur (429 `guest_limit`) en hoogstens 2 open onbetaalde (409 `guest_open_orders`).
- **Bevestigingsmail** via de queue en Graph (ADR 0019): een bestelling op rekening meteen na het plaatsen, een online bestelling pas na de betaling. Een gast krijgt een link met zijn token (`?k=`, versleuteld bewaard in `web_orders.guest_token_sealed`), zodat hij de bestelling ook in een andere browser opent. Zonder mail of webadres gaat er niets (alleen een logregel).

## Reden
De shop blijft de enige plek met cookies van de klant; de API kent alleen een kort token dat de shop meestuurt. Dat houdt CSRF en cookiebeleid in de shop en laat de API stateless. Mailen vanuit de bestelflow zelf (in plaats van een listener) houdt de kernbestanden ongemoeid.

## Gevolg
- De Node-shop moet `X-Shop-Session` en `X-Shop-Visitor` meesturen en de pagina's `e-mail-bevestigen/` en `wachtwoord-herstellen/` aanbieden (volgende stap van de omzetting).
- Migraties 0474 (`shop_sessions`) en 0475 (`web_orders.guest_token_sealed`).
