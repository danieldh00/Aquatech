# Stand 2026-12-12: rollen, rechten en gebruikersbeheer (fase 1a)

## Wat er staat
- **Domein `Team`** (`backend/app/Domains/Team/`), alleen de backend:
  - De lijst met rechten (`Rights`) met de sleutels van de oude app, zonder `uitbesteden` en `hoofdbeheer`.
  - Tabel `roles` met de vijf standaardrollen; gebruikers hebben een rol, een uitgeschakeld-moment, een telefoonnummer en de markering "uitnodiging open".
  - Middleware `right:<sleutel>`; een uitgeschakeld account wordt overal geweigerd.
  - Routes onder `/api/team` (recht `beheer`): rechten, rollen (lijst, toevoegen, wijzigen, verwijderen) en medewerkers (lijst met zoeken, filter en pagina's; toevoegen, wijzigen, uitschakelen, inschakelen, uitnodiging opnieuw, 2FA van een ander uitzetten).
  - De mail "wachtwoord instellen" en de openbare route `POST /api/team/set-password`.
- **`/api/me`** geeft nu ook `role` en `rights`.
- **2FA** is alleen nog verplicht met het recht `beheer`.
- **Migraties** 0020 en 0021. Bestaande accounts krijgen de rol beheerder; `auth:create-owner` ook.
- **Besluit:** ADR 0020.

## Wat nog niet
- De schermen in de SPA: gebruikers, rollen en `/app/wachtwoord-instellen`. Tot dat scherm er is, werkt de link uit de mail nog niet voor een gebruiker.
- Klantaccounts en klantrollen in het gebruikersbeheer (domein Klanten).
- De import van gebruikers en eigen rollen uit de oude database.
- Een gebruiker definitief verwijderen; uitschakelen is er wel.
- "Wachtwoord vergeten" voor de gebruiker zelf; de beheerder stuurt de mail opnieuw.

## Keuzes van de bouwer
Alle in ADR 0020:
- Alle rollen als rij, ook de standaardrollen, met een kolom `is_default`.
- De vaste rol beheerder is in zijn geheel niet te wijzigen, ook de naam niet (de oude app liet naam en omschrijving toe).
- `needs` werkt over de hele keten (de oude app nam één stap).
- De uitnodiging is zeven dagen geldig, via een eigen wachtwoordbroker `invitations` in `config/auth.php`.
- Wie 2FA niet verplicht heeft, mag "Ingelogd blijven" gebruiken.
- Een beheerder die de 2FA van een ander uitzet, beëindigt ook diens sessies; de gebruiker krijgt een beveiligingsmail.
- Deze thread heeft kernbestanden gewijzigd (`bootstrap/app.php`, `config/auth.php`, `FortifyServiceProvider`, migraties), op opdracht van de kernthread.

## Handwerk voor de eigenaar
- Geen. De migraties draaien bij de uitrol mee; er is geen servertaak nodig.
