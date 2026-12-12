# Stand 2026-12-12: plan herkennen en tekening indienen (golf 4)

## Wat er staat
- Plan herkennen met de eigen AI-sleutel (ADR 0078): status, herkennen, leren en geleerde tellingen onder `/api/plan/*`; vaste uitkomst per afbeelding in `plan_recognitions`; daglimiet per organisatie.
- Tekening indienen zonder account onder `/api/public/drawing` (module `tekening-indienen`, standaard uit), contactgegevens in `plan_drawing_contacts`, mail aan het bedrijf, wissen na 60 dagen.
- Uitgang naar `api.anthropic.com`; ruimere timeout alleen voor herkennen.
- Bevroren in `hub/`: herkennen, tekeningen en de schermcode van de planner.

## Wat volgt
- Link naar de webshop en "Alles in winkelwagen" zodra de shop op de nieuwe API draait.
- `plan_omzetten`, "Offerte maken" en een concept-offerte voor een ingediende tekening (thread Offertes).
- AI-verbruik en kosten bijhouden zodra er een AI-domein is; meetcorpus.

## Handwerk voor de eigenaar
- Na de overstap: AI-sleutel controleren onder Beheer > Instellingen > AI; *Tekening indienen* aanzetten onder Beheer > Modules als dat gewenst is.
