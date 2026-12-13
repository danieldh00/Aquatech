# Werkorders-overzicht gelijk aan de oude app (2026-12-13)

Onderdeel van het ontwerp-pariteitswerk (ADR 0125), domein werkorders en planning.

Gedaan:
- Overzicht `/app/werkorders`: intro, vijf tegels, filters (zoeken, status, alleen mijn, ook gereed en geannuleerd, alleen zonder klantrecord), knoppen Koppel op naam, Nieuwe werkorder uit offerte, Prullenbak, Exporteer naar Excel, Urenstaat, Planning; kolommen Nummer, Klant en klus, Gepland, Uitvoerder, Status, Voortgang, Uren, Laatst gewijzigd.
- Backend: `counts` in de lijst, filter `unlinked`, `workorders.xlsx`, `workorders/link-customers`.

Bewust niet (nog) gelijk:
- Archief verbergen/tonen (algemene archieffunctie van de oude app bestaat nog niet in de nieuwe stack).
- Sorteren door op een kolomkop te klikken (de server sorteert vast op geplande datum).

Beelden oud/nieuw: `design-pariteit/werkorders-planning/` in de projectbestanden.
