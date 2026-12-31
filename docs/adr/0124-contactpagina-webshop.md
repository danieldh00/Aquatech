# ADR 0124: Contactpagina in de webshop

- Status: grotendeels geldig; "Niets bewaren" en de 503 zonder mail zijn vervangen door ADR 0191
- Datum: 2026-12-12
- Melding: TAK-0032

## Context

De webshop had geen contactpagina: de link Contact in de voet was een `mailto:`. De eigenaar wil een contactpagina met formulier, beschermd tegen spam (ADR 0121). Uit drie opzetten koos hij optie B: een navy balk met bel- en mailknop (zoals het blok op Over ons) en daaronder een smal formulier.

## Besluit

- **Shop (Node, server-rendered):** `GET /contact/` toont de balk (telefoon en e-mail uit de shopgegevens) en het formulier met naam, e-mail, telefoon (optioneel), bestelnummer (optioneel), onderwerp (vaste lijst) en bericht. `POST /contact/` weigert eerst een verzoek van een andere site, telt dan de limiet (5 per bezoeker per uur), behandelt het lokveld `website` als gelukt zonder iets te doen, eist een invultijd van minstens 2,5 s (verborgen veld `opened`, door de server gezet; de pagina is daarom `no-store`), controleert de captcha (actie `contact`) en verstuurt pas daarna. Na verzenden Post/Redirect/Get naar `?verstuurd=1`.
- **Nieuwe stack:** `POST /api/shop/contact` (shopsleutel, `ThrottleShopVisitors` 10 per minuut) valideert de velden (regelvelden zonder regeleinden, bericht 10-4000 tekens), laat SpamGuard de limieten per bezoeker (5) en per e-mailadres (3 per uur), het lokveld en de invultijd controleren, en zet `ContactMail` (versleuteld in de wachtrij, `ShouldBeEncrypted`) in de wachtrij naar het e-mailadres uit het bedrijfsprofiel, met de bezoeker als antwoordadres. 202 bij succes (ook bij het lokveld), 503 `mail_unavailable` zonder mail of bedrijfsadres.
- **Niets bewaren:** het bericht staat alleen in de mail. Het auditlog krijgt `webshop.contact_sent` met alleen het onderwerp, nooit naam, adres of tekst.
- **Onderwerpen:** dezelfde vijf sleutels in `ContactSubjects` (PHP) en `SUBJECTS` in `webshop/contact.js`.

## Gevolgen

- Zonder ingestelde mail of bedrijfsadres toont de pagina wel bellen en mailen; versturen geeft een duidelijke melding.
- De oude app (eigen stand) mailt met zijn eigen mailserver; na de overstap gaat het via de API en Graph.
- Geen nieuwe tabel of migratie.
