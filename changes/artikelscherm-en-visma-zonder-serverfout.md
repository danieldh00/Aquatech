---
titel: Artikelscherm en Visma-instellingen geven geen serverfout meer
---

## Nieuws
- [voorraad] Het artikelscherm toont bij elke reservering het artikel en de laatste wijziging.
- [facturen] Visma-instellingen opslaan zonder gekoppelde omzetgroepen geeft geen foutmelding meer.

## Changelog
`ShowStockArticleController` selecteert `article_id` en `updated_at` van reserveringen; `UpdateVismaSettingsController` leest `articles` via `$request->array()` (Melding: TAK-0109).
