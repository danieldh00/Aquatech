---
titel: Modules aan/uit werkt nu overal, bewaartermijnen worden toegepast
---

## Nieuws
- [beheer] Zet je in Beheer > Modules een module uit, dan verdwijnen de bijbehorende menu's en weigert de app ook het opslaan daarin: Artikelen en voorraad, inkoop, voorraadtelling, planning, afspraaklink, plan herkennen met AI, nieuws, KPI's en de webshop (bestellen, bestellen als gast, voorraadmelding).
- [beheer] Automatische bestelvoorstellen worden weer elk uur bijgewerkt zolang die module aan staat.

- [beheer] De bewaartermijnen uit Beheer > Instellingen worden nu elke nacht toegepast: IP-adressen in het auditlog en bij inlogsessies na de IP-bewaartermijn, auditregels en AI-kostenregels na de auditbewaartermijn.
- [beheer] Foutopsporing in Beheer > Instellingen werkt weer: beheerders zien bij een fout de oorzaak en plek in de foutmelding.
- [beheer] De limiet "AI-aanvragen per uur per bezoeker" geldt weer voor plan herkennen met AI.

## Changelog
Modules-schakelaars worden op de server afgedwongen via één lijst (`Settings\ModuleRoutes`, middleware `EnforceModuleRoutes`); menu en schermroutes volgen de module. Test bewaakt dat elke ingelogde route een recht heeft (`RouteRightsTest`).
Bewaartermijnen (AVG): dagelijkse ronde `Audit\Retention`, databasefunctie `audit_log_apply_retention` (auditlog blijft verder alleen-toevoegen), `model:prune` en `auth:clear-resets invitations` ingepland.
Foutopsporing (`debugMode`, middleware `Logboek\AddDebugDetails`), uurlimiet `aiHourlyPerIp` bij plan herkennen, webshop-schakelaars planner/Analytics/Clarity als `features` in `GET /api/shop/content`.
