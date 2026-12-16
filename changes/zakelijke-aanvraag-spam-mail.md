---
titel: Zakelijk account aanvragen met spamcontrole en antwoordmail
---

## Nieuws
- Een klant die vanuit Mijn account een zakelijk account aanvraagt, wordt gecontroleerd op spam (lokveld en invultijd), net als bij registreren.
- Keurt een beheerder een aanvraag voor een zakelijk account goed of af, dan krijgt de klant daar een mail over.

## Changelog
Melding: TAK-0064. Storefront (Node): het formulier *Zakelijk account aanvragen* op Mijn account heeft een verborgen veld `opened` (`formStamp`) en `api-shop-accounts.js` `requestBusiness` stuurt `website` (leeg) en `form_ms` mee. API: `BusinessRequestController` roept `SpamGuard` aan (actie `business_request`, invultijd verplicht, captcha niet verplicht); `UpdateCustomerController` mailt de klant via `BusinessDecisionNotice`/`BusinessDecisionMail` als een beheerder een openstaande aanvraag goedkeurt of afwijst (alleen bij een open aanvraag en met mailinstellingen). De mail naar het bedrijf bij een aanvraag bestond al (`BusinessRequestNotice`).
