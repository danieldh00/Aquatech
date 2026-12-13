---
titel: Modules aan/uit werkt nu overal
---

## Nieuws
- [beheer] Zet je in Beheer > Modules een module uit, dan verdwijnen de bijbehorende menu's en weigert de app ook het opslaan daarin: Artikelen en voorraad, inkoop, voorraadtelling, planning, afspraaklink, plan herkennen met AI, nieuws, KPI's en de webshop (bestellen, bestellen als gast, voorraadmelding).
- [beheer] Automatische bestelvoorstellen worden weer elk uur bijgewerkt zolang die module aan staat.

## Changelog
Modules-schakelaars worden op de server afgedwongen via één lijst (`Settings\ModuleRoutes`, middleware `EnforceModuleRoutes`); menu en schermroutes volgen de module. Test bewaakt dat elke ingelogde route een recht heeft (`RouteRightsTest`).
