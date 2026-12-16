---
titel: Spamcontrole op registreren, wachtwoord vergeten en afrekenen
---

## Nieuws
- De formulieren Registreren, Wachtwoord vergeten en Afrekenen (als gast) sturen nu een verborgen lokveld en de invultijd mee naar de webshop-API. Zonder die velden weigert de API het formulier.

## Changelog
Melding: TAK-0063. Storefront (Node): `form-fill.js` (`formStamp`, `fillMsOf`) zet een verborgen veld `opened` in de formulieren Registreren, Planner-aanmelding, Wachtwoord vergeten en Afrekenen; `api-shop-accounts.js` en `api-web-orders.js` sturen `website` (leeg) en `form_ms` mee. De captcha controleert de shop zelf (een token kan maar één keer worden gecontroleerd) en wordt niet doorgestuurd. API: `SpamGuard::check(…, $required, $captchaRequired)`; register, forgot-password en gastbestelling zijn `required` (invultijd verplicht), zonder captchatoken verplicht.
