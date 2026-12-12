---
titel: Webshop: zakelijk bestellen in de API-stand
---

## Nieuws

## Changelog
- Webshop in API-stand: btw verleggen bij levering binnen de EU buiten Nederland voor een zakelijke klant met een goedgekeurd btw-nummer. De API beslist (VIES-controle, bewijs op de bestelling) en de factuur krijgt 0% met de vermelding (ADR 0092).
- Webshop in API-stand: het groothandelsvenster werkt met de groothandelsvlag en de klantkorting uit de API. "Opnieuw bestellen" haalt de regels uit het orderdetail.
- Webshop in API-stand: een zakelijk account aanvragen via `POST /api/shop/account/business-request`.
