# 0059 Achtergrondrondes webshop: vervallen, verzendmail, labels opruimen; begrensde uitgang

Datum: 2026-12-12. Status: aangenomen.

## Besluit
- De rondes staan in `backend/routes/console.php` (`Schedule::call`, elk met een naam en `withoutOverlapping`) en draaien in de container `scheduler` (`schedule:work`). Geen servercommando voor de beheerder.
- **Onbetaalde bestellingen vervallen** (elk uur, `UnpaidOrders`): online, nieuw, niet betaald en ouder dan 24 uur (`holdHours` van de oude shop). Eerst Mollie opnieuw vragen; loopt een betaling nog, dan blijft de bestelling staan. Anders annuleren en reservering vrijgeven via `OrderCancellation` (dezelfde code als annuleren door een medewerker), audit `webshop.order_lapsed`. Ruimt ook een bestelling op die voorraad vasthoudt zonder betaalrij.
- **Verzendmail** (elke 5 min, `ShipmentMails`): één mail per zending (`web_order_shipments.mail_sent_at`, migratie 0521, eerst geclaimd, dan in de mailqueue). DPD wacht op de volgcode (hoogstens 2 uur), andere methodes en afhalen gaan meteen. Met volglink (`tracking.dpd.de`), deellevering of compleet, afhalen = "ligt klaar". Zonder mailinstellingen wordt niets geclaimd; zendingen ouder dan 3 dagen krijgen geen mail meer.
- **Geparkeerde DPD-labels** (elk uur, `ShippingLabels::sweepParked`): een geparkeerd label wordt alsnog bij zijn zending opgeslagen; daarna, of als de zending weg is, wordt het bestand verwijderd. Lukt opslaan na 7 dagen nog niet, dan weg met een foutregel in het log (het bevat een adres).

## Uitgaand netwerk (aanvulling, 2026-12-12)
**Aanleiding.** `ops/compose.yaml` gaf alleen `queue` en `scheduler` een uitgang (netwerk `egress`), maar `app` doet ook externe aanroepen binnen een verzoek: online betalen starten en de status opvragen (Mollie, ook vanuit de webhook), DPD-labels en de DPD-verbindingstest, adres opzoeken (PDOK) en btw-nummer controleren (VIES). Die zouden in productie falen.

**Inventaris** (alle `Http::`-aanroepen in `backend/app`, 2026-12-12):

| Host | Wat | Container |
|---|---|---|
| `api.mollie.com` | betaling starten, status, terugbetalen, afstemmen | app, queue, scheduler |
| `wsshipper.dpd.nl`, `wsshippertest.dpd.nl` | inloggen + label (live / test) | app |
| `login.microsoftonline.com`, `graph.microsoft.com` | token + mail versturen (Graph) | queue |
| `api.pdok.nl` | adres bij postcode | app |
| `ec.europa.eu` | VIES btw-nummer | app |
| `identity.vismaonline.com`, `eaccountingapi.vismaonline.com` | Visma inlog en API (ADR 0051) | app, queue, scheduler |
| `identity-sandbox.test.vismaonline.com`, `eaccountingapi-sandbox.test.vismaonline.com` | Visma sandbox | app, queue, scheduler |

Geen uitgaande aanroep: AI-koppeling (alleen eigen OAuth en MCP-eindpunt), imports uit de oude database, `tracking.dpd.de` (alleen een link in de verzendmail).

**Besluit.** Eén begrensde uitgang voor de hele stack, geen container met vrije toegang tot internet:
- Nieuwe service `uitgang` (het bestaande nginx-image van `web`, eigen config `ops/docker/web/egress.conf`) is de enige in `egress`. `app`, `queue` en `scheduler` zitten op het interne netwerk `uitgang`.
- De toegestane hosts zijn netwerkaliassen van `uitgang`: Laravel roept gewoon `https://api.mollie.com` aan en komt bij `uitgang` uit. nginx (`stream`, `ssl_preread`) leest de SNI-naam en geeft de TLS-verbinding ongewijzigd door als de naam op de lijst staat; anders wordt de verbinding geweigerd. Geen proxyinstelling in PHP en geen codewijziging.
- TLS blijft van begin tot eind: `uitgang` ziet geen sleutels, tokens of inhoud, en PHP controleert het echte certificaat. Het log van `uitgang` heeft alleen de hostnaam en het aantal bytes.
- `uitgang` gebruikt publieke DNS-resolvers (Docker-DNS zou de aliassen met zichzelf beantwoorden).
- Een nieuwe externe host = één regel in `egress.conf` én één alias in `ops/compose.yaml`. `ops/smoke-test.sh` controleert dat beide lijsten gelijk zijn en dat elke `https://`-host in `backend/app` erop staat, en test in CI dat een toegestane host werkt en een andere host of andere SNI-naam niet.

**Afgewezen.** (1) `app` direct in `egress`: elke kwetsbaarheid in de PHP-container die aan internet hangt kan dan overal heen. (2) Alle aanroepen naar de queue: PDOK, VIES, betaling starten en een DPD-label wachten op het antwoord voor de gebruiker; een queue-omweg maakt dat traag en ingewikkeld zonder winst, want de queue heeft dezelfde uitgang nodig. (3) Een HTTP-proxy (Squid) met `HTTPS_PROXY`: een extra image en een proxyinstelling in elke HTTP-client; de SNI-doorgifte doet hetzelfde met het image dat er al is.

**Gevolg.** Komt met de gewone stackupdate (servertaak 0002) mee; geen servertaak of handwerk. Een host die van IP wisselt werkt gewoon (DNS per verbinding, 5 min geldig). Een koppeling met een host die een organisatie zelf invult (zoals eigen SMTP of een webhook) past niet in deze vaste lijst en vraagt dan een nieuw besluit.

## Nog niet
- Betalingsherinnering na een uur, bevestigingsmails (ADR 0048), mail bij retourstatus.
