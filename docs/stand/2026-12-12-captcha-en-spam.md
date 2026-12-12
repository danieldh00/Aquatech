# Captcha en spambeveiliging (2026-12-12)

## Wat
- `SpamGuard`, `CaptchaSettings`, `CaptchaVerifier` (domein Settings, ADR 0121): limieten per bezoeker en e-mailadres, lokveld, invultijd, captcha (Cloudflare Turnstile of Google reCAPTCHA v3), audit bij weigering.
- Beheer > Captcha en spam (`/app/beheer/captcha`, `GET|PUT /api/admin/captcha`).
- Tekening indienen: alle lagen verplicht, captcha in de plannerbrug; CSP van de plannerpagina staat beide diensten toe.
- Shoproutes van de API (registreren, wachtwoord vergeten, gastbestelling, offerte aanvragen): lagen als de shop ze doorgeeft.
- Offerte aanvragen: daglimiet (10 per account, 100 per organisatie) en een duidelijke melding in de shop.
- Overname: `captcha` en `captchaSecret` op overgenomen.

## Handwerk voor de eigenaar
- Voor Turnstile: een sitesleutel en geheim aanmaken in het Cloudflare-dashboard (Turnstile, modus *Invisible* of *Managed*) en invullen in Beheer > Captcha en spam. Zonder iets te doen blijft de overgenomen reCAPTCHA-sleutel werken.

## Open
- De Node-shop geeft lokveld, invultijd en token nog niet door aan de API en leest zijn captcha nog uit de eigen database.
