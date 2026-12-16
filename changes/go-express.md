---
titel: GO! Express-koppeling voor transportopdrachten
---

## Nieuws
- [beheer] Nieuw in Beheer > Koppelingen: GO! Express. Vul gebruikersnaam, wachtwoord, klantnummer en station van GO! in, kies welke transporteur GO! is, het ophaalvenster, ons adres en per service de grenzen per collo (gordelmaat, lengte, gewicht; voor pallets alleen gewicht). Leeg = niet controleren.
- [voorraad] Gaat een transportopdracht met GO!, dan staat onder Zendingseenheden het blok GO! Express: kies service, ophaaldag en -tijd, controleer de adressen en kies Aanmelden bij GO!. Het vrachtbriefnummer en het label komen terug (Label printen), met een link om de zending te volgen. Annuleren bij GO! kan tot twee uur voor het ophalen. Een collo boven de grenzen vraagt eerst om bevestiging; een fout van GO! staat letterlijk in beeld en er wordt dan niets aangemeld.

## Changelog
- Nieuw: GO! Express (`Transport\Go\*`): instelling `goExpress` (intern, wachtwoord versleuteld), routes `GET|PUT /api/admin/go-express` + `POST …/test` (recht `beheer`), `GET /api/purchasing/transport-orders/{id}/go[/label]` en `POST …/go/register|cancel` (recht `voorraad`, eigen limiet). Kolommen `carrier_*` op `shipment_transport_orders` (migratie 0630); label versleuteld opgeslagen. `CarrierLimits` haalt de grenzen uit de koppeling. Uitgaand verkeer naar ws.api.general-overnight.com en ws-tst.api.general-overnight.com toegestaan. Scherm `GoExpressView.vue`, paneel `GoPanel.vue`. Melding: TAK-0035 (deel 3).
