# Mobiele app, deel 1: basis op /pwa (Melding: TAK-0036)

1. **Wat er staat:** eigen pagina `/pwa/` van de frontend-build (eigen bundel, hoofdbundel blijft binnen 50 KB), installeerbaar (manifest, iconen, service worker zonder cache), startscherm met zoeken (bestaande `/api/search`) en snelknoppen, ☰-menu gelijk aan het pc-menu. Module `pwa` (Beheer > Modules, Dashboard en app) en recht `pwa` (Beheer > Rollen); migratie 0623 geeft de rol beheerder het recht. Inloggen keert terug naar `/pwa/`.
2. **Wat nog niet:** inkooporder snel bijwerken (statusknoppen, datums, logboek), Gesprek vastleggen (Delen vanuit WhatsApp + Plakken), ontvangst met scanner en foto's, artikelscherm, Aandacht nodig, pushmeldingen.
3. **Keuzes van de bouwer:** ADR 0151 (eigen entry zoals de planner, scope `/`, geen offline, adressenlijst voor het menu).
4. **Handwerk voor de eigenaar:** andere rollen dan beheerder het recht Mobiele app geven in Beheer > Rollen. Installeren: open `/pwa` in Chrome op Android en kies "Toevoegen aan startscherm".
