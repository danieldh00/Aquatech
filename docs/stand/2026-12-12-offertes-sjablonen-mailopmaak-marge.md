# Stand 2026-12-12: offertesjablonen, mail-opmaak en marge in de editor

## Wat er staat
- **Offertesjablonen** (ADR 0112): `GET|PUT|DELETE /api/quotes/templates`, kaart *Sjabloon* in de offerte-editor (kiezen, toevoegen, bewaren als sjabloon, verwijderen), grenzen 30 sjablonen en 60 regels, oude instelling `quoteTemplates` overgenomen.
- **Marge in de editor** (ADR 0112): `POST /api/quotes/margin`, per regel en in totaal na korting, alleen met recht en module Nacalculatie, in PHP in centen; kaart *Marge* (alleen intern) en regel "marge X%" of "geen kostprijs".
- **Mail-opmaak** (ADR 0113): Beheer > Instellingen > Mail-opmaak (`/beheer/mailopmaak`), voorbeeld in een iframe met sandbox, testmail naar jezelf; alle HTML-mail gaat door `MailFrame` in `GraphTransport`; oude instelling `mailLayout` overgenomen.
- In de instellingenmap staan `quoteTemplates` en `mailLayout` nu op `overgenomen`.

## Wat nog niet
- Opmaak per mailsoort; de oude mailteksten per soort blijven in het archief.
- Marge in de offertelijst.

## Keuzes van de bouwer
- Sjablonen als instelling, geen tabel; toepassen vult alleen lege teksten in.
- Voorbeeldmail als door de server geleverde pagina (CSP laat geen inline stijl in `srcdoc` toe).

## Handwerk voor de eigenaar
- Geen. Geen migratie nodig (0321-0329 ongebruikt).
