# Websitecijfers
Visits, aanvragen and Google results of aquatechservice.nl, counted by the website and shown in the Hub. Melding: TAK-0628.
Where: backend/app/Domains/SiteFigures/, frontend/src/views/websitecijfers/, frontend/src/api/site-figures.ts
ADR: 0195

- Menu: Aquatechservice > Websitecijfers, right `rapportages.inzien`. The period is in the address (`?periode=`): 7, 28, 91 or 364 days. The same screen is in the mobile app under `/pwa/websitecijfers`, right `mobiel.rapportages` (Melding: TAK-0665).
- `PUT /api/site-figures/aquatechservice` with the token of the website (Beheer > Koppelingen > Websites): `visits` (all four periods) and `search` (Google, or null: then the last ones stay). 401, 422 or 429. The fields: `Http/ReceiveFiguresRequest.php`.
- `GET /api/site-figures`: the last report per kind with `sent_at`. The screen warns after six hours without news.
- The Hub counts nothing itself; null means "not counted".
