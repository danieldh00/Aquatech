# Stand 2026-12-13: Beheer naast het oude scherm, deel 2 (AI-kosten)

- Nieuw: AI-kosten. Oud had `ai_usage` met per verzoek tokens en kosten; nieuw logt nu hetzelfde voor de twee AI-functies die in de nieuwe stack bestaan (plan herkennen, inkoopdocument inlezen). Kosten staan per verzoek vast (tarief van die dag).
- Open: andere AI-functies (producttekst, Past bij, kenmerken) loggen zodra ze zijn omgezet via `AiUsageRecorder`; oude verbruiksregels uit de oude database worden niet overgenomen; hoofdbeheerder-overzicht over alle organisaties ontbreekt (tussenvorm: één organisatie).
- Nog te doen in Beheer: Logboek, Aanvragen, Archief, Updates, Hersteltests, Terugzetten uit back-up, Webshop-inhoud met menu, Toegang, betalingsherinneringen, offerte-opvolging, bestelvoorstel-instelling.
