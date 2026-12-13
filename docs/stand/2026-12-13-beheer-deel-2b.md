# Beheer deel 2b (2026-12-13)

- Voorbeeld-PDF bij Documentopmaak (oude app: `POST /api/admin/document-layout/preview`), nu ook in de nieuwe stack.
- `AiModels::PRICES` nagelopen tegen de officiële prijslijst: Sonnet 5.5 cache-lezen 0,20 -> 0,10, Fable 5.2 toegevoegd. Haiku 5.5 heeft boven 100k promptlengte een hogere prijs; niet gemodelleerd.
- Bewust niet gebouwd (zie ADR 0017 en `DriveCheck`, ADR 0115): Updates-scherm, lokale hersteltest, terugzetten per record, onderhoudsmodus, Toegang (gasten/toegangscode). De nieuwe stack heeft geen hostscripts die statusbestanden schrijven, dus een scherm zou leeg blijven.
- Inloggen vertragen na mislukte pogingen: gedekt door de Fortify-limieten (5/min per e-mail+IP, 20/min per IP, lockout). must_change_password: uitgenodigde gebruikers zetten hun wachtwoord via een link; niet nodig. Eerste start: blijft `auth:create-owner`.
