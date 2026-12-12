# ADR 0113: Mail-opmaak voor uitgaande mail

**Status:** geldig · **Besluit van:** de bouwer (adviesoptie, ADR 0018), 2026-12-12 · **Vult aan:** ADR 0085

## Besluit
- **Instelling** `mailLayout` (intern, alleen via `/api/admin/mail-layout`, recht `beheer`): logo (document, eigen PNG of geen), positie en hoogte, kopstijl band of vlak, kop-, knop- en accentkleur, bedrijfsgegevens in de voet en eigen voettekst. Lege kleur = die van Documentopmaak, anders het kleurthema. Kleuren die te weinig contrast geven met witte tekst worden bij het opslaan weggelaten (kop 4,5; knop 3,0).
- **Toepassen op één plek:** `GraphTransport` (de enige uitgang) hult elke HTML-mail in `MailFrame` (tabelopmaak met inline stijlen, geschikt voor mailprogramma's). Een body die al een volledig document is (begint met `<!doctype` of `<html`) blijft ongemoeid. Gaat het opmaken fout, dan gaat de mail zonder opmaak weg; een mail gaat nooit verloren door de opmaak.
- **Voorbeeld:** de server tekent een voorbeeldmail met de nog niet opgeslagen opmaak en bewaart die 300 s onder een willekeurig token (per gebruiker). De SPA toont hem in een iframe met `sandbox` en `src` naar `/api/admin/mail-layout/preview/{token}`: de CSP van de app (`style-src 'self'`) laat geen inline stijlen toe in een `srcdoc`, en de voorbeeldpagina heeft zijn eigen strenge CSP. Een ander account krijgt 404.
- **Testmail** naar het eigen adres (`RenderedMail`, wachtrij); zonder mailverbinding 409 `mail_not_configured`. Audit: `mailopmaak_gewijzigd`, `mailopmaak_testmail`.
- **Import:** de oude waarde wordt overgenomen (`overgenomen`). De oude teksten per mailsoort (`mailLayout.templates`) blijven in het archief; de teksten van mails staan nu bij hun eigen scherm (offerte-instellingen, factuurinstellingen).

## Niet in deze stap
Een eigen opmaak per mailsoort en een lettertypekeuze (mailprogramma's vallen toch terug).
