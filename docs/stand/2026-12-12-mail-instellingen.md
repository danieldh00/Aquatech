# Mail: instellingen in de app en overname uit de oude app (2026-12-12)

## Wat
- Beheer > Instellingen, sectie *E-mail (Microsoft Graph)*: tenant-id, client-id, afzender en clientgeheim (versleuteld). Kaart *Testmail* met de herkomst van de gegevens.
- `MailAccount`: instellingen gaan voor de omgeving (`GRAPH_*`, `MAIL_FROM_ADDRESS`); per verzending gelezen.
- `mail:import-oud`: overname uit de oude database inclusief ontsleutelen van `mailGraphSecret` met de oude hoofdsleutel (getest met een waarde die de oude `vault.js` versleutelde).
- `gebruikers:wachtwoordlink`: noodroute zonder mail.
- `docs/omzetting/cutover.md`: volgorde mail overnemen → testmail → uitnodigen.

## Keuzes van de bouwer
In ADR 0047 (instellingen in de app met de omgeving als terugval, in plaats van alleen de omgeving uit ADR 0019).

## Handwerk voor de eigenaar
Geen tot de cutover; dan de stappen uit `docs/omzetting/cutover.md` (als servertaak).
