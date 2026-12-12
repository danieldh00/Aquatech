# ADR 0019: Mail via Microsoft Graph

**Status:** geldig · **Besluit van:** Daniël, 2026-12-12

## Besluit
De nieuwe stack verstuurt mail via Microsoft Graph als mailer. Elke mail gaat via een queue-job (database-queue). Na een wijziging van inloggegevens gaat er een beveiligingsmail naar de gebruiker. De opdracht `mail:test` controleert de inrichting.

Geen SMTP op poort 25.

## Reden
Graph werkt over https met een app-registratie, zonder uitgaande SMTP-poort. Via de queue blokkeert een trage of onbereikbare mailserver geen verzoek en kan een mislukte mail opnieuw.

## Gevolg
- De queue-container moet draaien, anders gaat er geen mail uit.
- De gegevens van de app-registratie staan alleen in de omgeving van de server, nooit in de repository.
- De mail "wachtwoord instellen" bij de overgang (ADR 0013) hangt hiervan af.
