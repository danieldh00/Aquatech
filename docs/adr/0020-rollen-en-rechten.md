# ADR 0020: Rollen, rechten en gebruikersbeheer in de nieuwe stack

**Status:** geldig · **Besluit van:** de eigenaar (uitgangspunten) en de bouwer (adviesopties, ADR 0018), 2026-12-12

## Besluit
- **Rechten:** één vaste lijst in de backend (`App\Domains\Team\Rights`), met dezelfde sleutels als in de oude app (`plannen`, `plannen.alle`, ..., `beheer`). Per recht: naam, uitleg, soort rol (medewerker of klant), `locked` en `needs`.
- **Vervallen rechten:** `uitbesteden` en `hoofdbeheer` gaan niet mee (ADR 0011: geen functies voor meer organisaties).
- **Rollen:** elke rol is een rij in `roles`, ook de vijf standaardrollen (beheerder, installateur, planner, picker, klant). De oude app bewaarde alleen afwijkingen van de standaard; dat vervalt.
- **Vaste rol:** de rol beheerder is niet te wijzigen. Het recht `beheer` is aan geen andere rol te geven.
- **Standaardrollen** (`is_default`) zijn niet te verwijderen. Een eigen rol alleen als geen gebruiker hem heeft.
- **`needs`:** een recht dat een ander recht nodig heeft, neemt dat mee, over de hele keten.
- **Toegang per route:** middleware `right:<sleutel>`. De volgorde is vast: uitgeschakeld account (401), verplichte 2FA (403), recht (403), en pas daarna het opzoeken van een id (404).
- **2FA:** verplicht voor wie het recht `beheer` heeft. Andere medewerkers mogen zonder 2FA werken en mogen dan ook "Ingelogd blijven" gebruiken. Dit vult ADR 0013 in. *Sinds 2027-01-01 geldt ADR 0198: ook verplicht met een recht op klanten, offertes, verkooporders of facturen.*
- **Nieuwe gebruiker:** de beheerder vult naam, e-mailadres en rol in. De gebruiker krijgt een mail "wachtwoord instellen" met een eenmalige link, zeven dagen geldig. Er zijn geen tijdelijke wachtwoorden; een beheerder kent nooit het wachtwoord van een ander.
- **Uitschakelen** in plaats van verwijderen: inloggen wordt geweigerd, open sessies en "Ingelogd blijven" vervallen.
- **Laatste beheerder:** de laatste actieve gebruiker met `beheer` is niet uit te schakelen en houdt een rol met `beheer`. Niemand schakelt zijn eigen account uit.
- **Klantaccounts** komen met het domein Klanten. Het gebruikersbeheer toont en wijzigt alleen medewerkers.

## Reden
De sleutels gelijk houden maakt de import uit de oude database een kopie. Alle rollen als rij is eenvoudiger dan standaard plus afwijking: één bron, gewone queries, geen samenvoegcode. 2FA voor iedereen verplichten kost monteurs en pickers elke dag tijd, terwijl het risico bij het beheer zit. Een link in plaats van een tijdelijk wachtwoord voorkomt dat wachtwoorden via chat of papier rondgaan.

## Gevolg
- De link wijst naar het scherm `/app/wachtwoord-instellen` van de SPA en wordt opgebouwd uit het ingestelde webadres van de app, nooit uit het verzoek. De mail moet werken (ADR 0019).
- Het instellen van het wachtwoord is een openbare route (`POST /api/team/set-password`) met een limiet per adres van de bezoeker. Het token is het bewijs.
- Dezelfde mail dient als "wachtwoord kwijt": de beheerder stuurt hem opnieuw. Een eigen "wachtwoord vergeten" voor de gebruiker bestaat niet.
- De kolom `must_change_password` staat aan vanaf de uitnodiging tot het wachtwoord is ingesteld. De app toont daarmee "uitnodiging open".
- Een wijziging van de standaardrollen in een latere versie is een migratie, geen codewijziging alleen.
- De SPA toont en verbergt op basis van `rights` uit `/api/me`. De API controleert zelf.
