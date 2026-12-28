---
titel: WordPress-shop met een wit beheerscherm
---

## Changelog
- De WordPress-container gebruikt dezelfde PHP-instellingen als gewone hosting, zodat een losse lege regel in een plugin `/wp-admin/` niet meer wit maakt. Servertaak 0024 meldt na het terugzetten en met `--diagnose` welk bestand die tekst meestuurt.
