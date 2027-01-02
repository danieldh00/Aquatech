# Websitecijfers
Visits, aanvragen and Google results of aquatechservice.nl, counted by the Hub when it shows the website, and otherwise by the website itself. Melding: TAK-0628, TAK-0635.
Where: backend/app/Domains/SiteFigures/, backend/app/Domains/Website/{Statistics,SearchConsole,Clarity}/, frontend/src/views/websitecijfers/, frontend/src/api/site-figures.ts
ADR: 0195, replaced by 0196 on a Hub that shows the website

- Menu: Aquatechservice > Websitecijfers, right `rapportages.inzien`. The period is in the address (`?periode=`): 7, 28, 91 or 364 days. The same screen is in the mobile app under `/pwa/websitecijfers`, right `mobiel.rapportages` (Melding: TAK-0665).
- `PUT /api/site-figures/aquatechservice` with the token of the website (Beheer > Koppelingen > Websites): `visits` (all four periods) and `search` (Google, or null: then the last ones stay). 401, 422 or 429. The fields: `Http/ReceiveFiguresRequest.php`.
- `GET /api/site-figures`: the last report per kind with `sent_at`. The screen warns after six hours without news.
- Null means "not counted".
- A Hub with `WEBSITE_HOSTS` counts itself (`VisitFigures::areHere()`, `here: true` in the answer) from the tables with the history that came along; what the website sends is then not shown. Only then the screen has the tabs Bezoek, Google and Clarity (`?deel=`).
- An aanvraag counts when it came through the form (`Kpis`); a mail does not.
- Google: `GET /api/website/figures/google`, the last four weeks next to the four before, kept for six hours. `POST .../google/index` asks for the next few pages whether they are in the index; the screen repeats it until nothing is left. "Verbeteren" opens the page that fits the search (`SearchTargets`).
- Clarity: `GET /api/website/figures/clarity?days=`, from `site_clarity_days`. Microsoft gives at most three days back, so the history is what was kept.
- How it gets there (`SearchConsoleUpdate`, `ClarityUpdate`, every 15 minutes): see website.md.
