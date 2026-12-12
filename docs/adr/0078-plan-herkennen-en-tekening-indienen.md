# ADR 0078: Plan herkennen met de eigen AI-sleutel en tekening indienen zonder account

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0075 (rekenkern), ADR 0076 (plan-API), ADR 0077 (plannerpagina), ADR 0059 (uitgang)

## Besluit
- **Plan herkennen draait op de API-sleutel van de organisatie** (instelling `anthropicApiKey`, geheim), nooit op een abonnement. `aiEnabled` zet het uit, `aiModel` kiest het model (standaard het standaardmodel van de AI-instellingen), `aiDailyLimit` begrenst het aantal herkenningen per dag (geteld in de cache per organisatie en kalenderdag in Europe/Amsterdam). De routes zijn dezelfde als in de oude app, zodat de schermcode van de planner ongewijzigd blijft: `GET /api/plan/status`, `POST /api/plan/analyze`, `GET /api/plan/learned`, `POST /api/plan/learn` (recht `plannen`, module `beregening`, eigen limieten). Planners zonder account gebruiken geen AI.
- **Laravel-HTTP-client, geen SDK** (beslisladder): de Messages API is één POST, en de andere externe diensten (Visma, Mollie, DPD) gaan ook via `Http`; zo testen we met `Http::fake` en komt er geen dependency bij. Afgewezen: de officiële PHP-SDK (vier extra pakketten voor één aanroep). Fouten vertalen we zelf op status en `error.type` (sleutel, tegoed, model, overbelast); 500/529 en een verbroken verbinding krijgen één nieuwe poging. Eén verzoek met de afbeelding, JSON-schema als uitvoerformaat, adaptief denken op effort `medium`, `max_tokens` 16000, server-side fallback (`fallbacks: default`) als het model weigert; weigert een account de fallback-beta, dan één keer opnieuw zonder. Prompt en schema zijn letterlijk die van de oude `plan-analyzer.js`; `RecognitionPrompt::version()` (hash van prompt en schema) hoort bij de opgeslagen uitkomst.
- **Vaste uitkomst per tekening** (tabel `plan_recognitions`, migratie 0573): dezelfde afbeelding (SHA-256), hetzelfde model en dezelfde promptversie geeft de bewaarde uitkomst zonder kosten of daglimiet; `fresh: true` vraagt opnieuw. Het antwoord van de AI wordt altijd gecontroleerd (`RecognitionPrompt::validate`: bekende soorten, coördinaten binnen de afbeelding, korte teksten).
- **Leren** zoals oud: de browser stuurt alleen tellingen per kleurvakje (versie 1, 1536 vakjes). Eén keer per herkenning door degene die herkende, of bij een goedgekeurd plan met recht `plannen.goedkeuren` (één rij per plan, telt dubbel). `learned` telt op over de organisatie, 60 s in de cache.
- **Uitgang**: `api.anthropic.com` staat in de SNI-lijst van de uitgang (`egress.conf` + alias in compose). Alleen `/api/plan/analyze` krijgt 240 s in nginx (de SDK wacht tot 230 s); de rest van de API houdt 60 s, nu per location ingesteld.
- **Tekening indienen zonder account** (module `tekening-indienen`, standaard uit): `GET /api/public/drawing` (formulier aan/uit, bedrijfsnaam, limieten), `GET /api/public/planner-catalog` (assortiment voor de planner zonder account) en `POST /api/public/drawing`. Het plan krijgt geen eigenaar, status `ter_controle`, herkomst `openbaar`; de contactgegevens staan apart in `plan_drawing_contacts` (migratie 0574, met toestemmingsmoment) en verdwijnen met het plan. Het bedrijf krijgt een mail (queue) als in het offerteprofiel een e-mailadres staat. Geen persoonsgegevens in het auditlog.
- **Misbruik**: de nieuwe stack heeft geen captcha. In de plaats: honingpot `website` (antwoord gelijk aan een succes), limiet per bezoeker (10 per uur), plafond van 30 per organisatie per dag, 40 MB aan wachtende tekeningen en 2 MB per tekening. Een captcha komt pas terug als blijkt dat dit niet genoeg is.
- **AVG**: een ingediende tekening die na 60 dagen nog op controle wacht wordt dagelijks gewist (scheduler, 03:50), met de contactgegevens; de tijdlijn houdt dan geen naam of tekening (zoals handmatig wissen).

## Niet in deze stap
- Verbruik en kosten per AI-aanroep bijhouden (er is nog geen AI-domein); nu alleen audit `plan_herkend` / `plan_herkenning_mislukt`.
- Het meetcorpus (`/api/plan/corpus`) van de oude app; `planCorpus` blijft uit.
- Een concept-offerte voor de indiener (wacht op de offertes in de nieuwe stack).
- `?org=` bij indienen wordt genegeerd: er is één organisatie (ADR 0011).

## Gevolg
- De beheerder vult de AI-sleutel in onder Beheer > Instellingen > AI en zet *Tekening indienen* aan onder Beheer > Modules als hij dat wil; tot dan werkt de planner met lokale herkenning.
- Een nieuwe externe AI-aanroep gebruikt dezelfde sleutel en de SDK, staat in de uitgang en heeft een eigen limiet.
