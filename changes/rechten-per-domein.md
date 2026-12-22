---
titel: Rechten per domein
bump: minor
---

## Nieuws
- [beheer] Per rol stel je nu per domein in wat iemand mag: Geen, Inzien, Bewerken of Volledig, met extra acties zoals Terugbetalen of Correctie boeken (Beheer > Rollen). Begin eventueel vanaf een sjabloon, zoals Picker / Magazijn.
- [beheer] Inkoopprijzen, marges, nacalculatie, verkoopprijzen en contactgegevens van klanten zet je per rol apart aan of uit. Uit betekent echt weg: ook in exports, pdf's, de mobiele app en de AI-koppeling.
- [beheer] Bestaande rollen houden alles wat ze konden. Loop ze na en zet lager wat niet nodig is.
- Mag je iets alleen inzien, dan zie je het scherm zonder knoppen om te wijzigen.

## Changelog
- Rechten per domein met niveaus en gevoelige gegevens (ADR 0168, Melding: TAK-0338): catalogus `Team\Rights`, middleware `right:<domein>` kiest het niveau op methode, `HideSensitiveFields` laat velden weg in elk JSON-antwoord, exports, pdf's en MCP-tools volgen dezelfde rechten.
- Migratie 0653 zet bestaande rollen om zonder verlies van toegang.
- Webshopbestellingen, retouren, webshop-inhoud, instellingen en systeem vragen niet langer het recht `beheer`, maar hun eigen domein.
- Rol-editor met matrix, sjablonen en samenvatting; `UiEditArea` maakt een scherm alleen-lezen.
