# ADR 0065: MCP-server in de nieuwe stack; bestaande AI-koppelingen overnemen

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0025 (en vervangt daarvan "bestaande toestemmingen worden niet geïmporteerd")

## Besluit
- **Zelfde contract als de oude app.** Het MCP-eindpunt (`POST /api/mcp`, voor AI-apps `/app/mcp` via nginx) spreekt JSON-RPC zonder sessies en zonder eigen stroom, met dezelfde protocolversies, dezelfde instructietekst, batches van hoogstens vijf, de controle op `Origin` en `Mcp-Protocol-Version`, dezelfde limieten (per bezoeker 1200 per minuut, per koppeling 120 berichten per minuut, per gebruiker per soort tool per uur) en dezelfde toolnamen, invoerschema's en antwoordvelden. Een gekoppelde AI-app merkt de overstap niet.
- **Nu omgezet:** `zoek_klant`, `maak_klant`, `klant_details`, `zoek_artikelen`, `prijs_voor_klant` (prijzen alleen via `ShopPricer` en de bestaande prijsregels), `status_opvragen` (facturen en webshopbestellingen), `openstaande_debiteuren`, `maak_rapport_excel` (openstaande facturen en voorraadlijst) en het overzicht voor Beheer (`/api/admin/ai-connector/tools`).
- **Wacht op golf 4** (offertes, werkorders, uren, planner): `maak_concept_offerte`, `maak_concept_werkorder`, `boek_uren`, `boek_materiaal`, `plan_maken`, `plan_details`, `plan_omzetten`, plus in `status_opvragen` de soorten offerte en werkorder, in `klant_details` de recente offertes en werkorders, en het rapport `urenstaat`. Ze blijven bestaan als naam en geven een leesbare melding ("tijdelijk niet beschikbaar, volgt later"), zodat de AI-app dat aan de gebruiker kan zeggen in plaats van "onbekende tool". *Bijgewerkt (ADR 0070): met `plan_omzetten` zijn alle tools van de oude app omgezet; de wachtlijst `ToolRegistry::WAITING` is vervallen.*
- **Excel-rapport via een pagina van de SPA.** De sessiecookie is `SameSite=Strict`; een directe API-link vanuit een AI-app komt dus zonder sessie binnen. De AI-app krijgt `/app/ai-rapport/<token>`; die pagina haalt het bestand met de sessie op (`GET /api/mcp-download/{token}`) en opent het opslaan. Het bestand staat 15 minuten in de cache onder de SHA-256 van het token, alleen voor de gebruiker die het maakte (anders 404), hoogstens 5 MB.
- **Bestaande koppelingen gaan mee** met `ai-koppeling:import-oud --auto` bij de eerste start (stap in `Status\Takeover`). Alleen toestemmingen die nog leven (niet ingetrokken, vernieuwen nog mogelijk) en alleen de hashes; de gebruiker wordt op e-mailadres gevonden. Een koppeling waarvan de gebruiker hier nog niet bestaat wacht tot een volgende start.
  - De tokens bevatten het id van de oude organisatie; een token wordt nu op zijn hash gezocht binnen de ene organisatie van deze installatie (tussenvorm, ADR 0011), dus dat deel telt niet meer mee.
  - Het oude `client_id` is met het geheim van de oude app ondertekend. Bij vernieuwen en intrekken telt zo'n id alleen voor een overgenomen toestemming (`imported_at`) met dezelfde hash; voor een toestemming van deze stack blijft de handtekening verplicht.
  - De vingerafdruk van het wachtwoord is leeg na de overname en wordt bij het eerste gebruik gebonden aan het wachtwoord van dat moment. Een later nieuw wachtwoord beëindigt de koppeling zoals altijd.

## Reden
Daniël: de AI-koppeling moet blijven werken. Opnieuw koppelen kost elke gebruiker handwerk en valt pas op als het misgaat. Een overname van alleen hashes geeft geen geheimen prijs en is idempotent.

## Gevolg
- Migratie 0091: `oauth_grants.imported_at`.
- Zolang de uitnodiging van een gebruiker open staat, weigert de controle per verzoek zijn koppeling (zonder hem in te trekken). Na het instellen van het wachtwoord werkt hij weer en wordt hij bij het eerste gebruik gebonden; opnieuw koppelen is niet nodig zolang het vernieuwingstoken leeft.
- De tools van golf 4 komen in die golf terug met hetzelfde contract; tot dan is `plan_maken` niet beschikbaar.
