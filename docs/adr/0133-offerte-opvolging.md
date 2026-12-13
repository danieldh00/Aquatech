# 0133 Offerte-opvolging in de nieuwe stack

Status: aangenomen (2026-12-13)

## Besluit
De automatische opvolging van gemailde offertes zonder reactie bestaat weer, zoals in de oude app (`quote-follow-up.js`). Migratie 0603 voegt `quotes.followup_count` en `quotes.followup_at` toe (met een deelindex op verzonden offertes); de oude stand wordt bij de overname van offertes meegenomen, zodat een klant geen tweede keer dezelfde herinnering krijgt.

- Instelling `quoteFollowUp` (alleen via `/api/admin/quote-follow-up`, recht `beheer`): na hoeveel dagen (2 tot 60) en hoeveel herinneringen (1 of 2). Aan en uit is de module Automatische opvolging. Zolang er hier niets is opgeslagen, gelden de waarden van de oude app uit het archief.
- Elk uur beslist `QuoteFollowUps::run` zelf wat aan de beurt is: status verzonden, geen antwoord, niet verwijderd of gearchiveerd, een geldig adres en een link. Een verlopen offerte of een offerte zonder bruikbaar adres of link krijgt nooit een herinnering en wordt afgehandeld. Een offerte die langer geleden is verstuurd dan alle herinneringen samen krijgt niets meer, ook niet bij het aanzetten.
- De herinnering wordt eerst vastgelegd (teller en tijdstip in één voorwaardelijke update) en daarna in de wachtrij gezet, zodat nooit dubbel wordt gemaild; mislukt het in de wachtrij zetten, dan wordt de claim teruggegeven. Mailtekst vast in het Nederlands of Engels (documenttaal van de offerte), met de link naar de online offerte en de PDF als bijlage (`QuoteMail`).

## Bewust niet
Eigen mailteksten per omgeving (ook de oude app had ze vast) en een herinnering na een bekeken maar niet beantwoorde offerte.
