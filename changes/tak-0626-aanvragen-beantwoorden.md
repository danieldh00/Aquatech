---
titel: Aanvragen beantwoorden vanuit de Hub
bump: minor
---

## Nieuws
- [klanten.bewerken] Beantwoord een aanvraag in de Hub zelf. De klant krijgt een gewone mail van aanvraag@aquatechshop.nl of aanvraag@aquatechservice.nl.
- [klanten.inzien] Het hele gesprek staat bij de aanvraag: het formulier, jullie antwoorden en wat de klant terugmailt, met bijlagen. Een nieuwe mail aan een van die adressen wordt vanzelf een aanvraag.
- [klanten.inzien] Antwoordt de klant, dan gaat de aanvraag weer open en krijgt de behandelaar een pushmelding.
- [beheer] Koppel de twee postvakken bij Beheer > Koppelingen > Websites. Op een testomgeving staat dit uit.

## Changelog
Conversations of an aanvraag by mail (Melding: TAK-0626, ADR 0193): migration 0687 (`inquiry_messages`, `inquiry_files`), `POST /api/inquiries/{id}/replies`, `.../retry`, `GET .../files/{file}`, `GET /api/admin/inquiry-mail` with automatic setup, a round every two minutes over two shared mailboxes with an app registration that Exchange limits to them, check `aanvraag-postvakken` in Bewaking and the push topic `aanvragen`.
