# 0136 Beheer-schermen in een eigen chunk, gebruiker verwijderen

Status: aangenomen (2026-12-13)

## Besluit
- De tabel van de Beheer-schermen (`router/screens-beheer.ts`, de laadfunctie van elk scherm en zijn eerste data) zit in een eigen chunk. De hoofdbundel kent alleen de paden (`routes.ts`, route-meta `screen`) en laadt die tabel bij het eerste Beheer-scherm; `warmScreen` start daarna scherm en data zoals voorheen. Een koude eerste bezoek aan Beheer kost één kleine extra ronde; het budget van 50 KB blijft staan (nu 47,1 KB). Een nieuw Beheer-scherm komt in `screens-beheer.ts` en in de tabel van `routes.ts`.
- Gebruiker verwijderen (`DELETE /api/team/users/{user}`) vraagt het eigen wachtwoord, weigert het eigen account en de laatste actieve beheerder en beëindigt eerst de sessies. Plannen, offertes en werkorders blijven staan zonder eigenaar (de kolommen zijn `nullOnDelete`), het auditlog houdt het kale id. De oude app droeg ze over aan een systeemgebruiker "Verwijderde gebruiker"; dat is bewust niet nagebouwd.
- Sleutels testen: AI-sleutel via een leesaanroep van het gekozen model (kost niets), captcha via de dummy-token-controle die al bij opslaan draait.
