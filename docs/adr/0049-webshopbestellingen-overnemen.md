# 0049 Oude webshopbestellingen overnemen

Datum: 2026-12-12 · Status: aangenomen · Vult aan: ADR 0046, ADR 0047

## Context
De oude app bewaart webshopbestellingen in één tabel `web_orders` met alles in een JSON-kolom `data` (regels, klantgegevens, adressen, verzending, betaling, totalen) en bedragen in euro's als decimale getallen. De nieuwe stack heeft `web_orders`, `web_order_lines` en `web_order_payments` met bedragen in hele centen (ADR 0046). Klanten en artikelen worden al overgenomen (`klanten:import-oud`, `artikelen:import-oud`). De eigenaar wil bij de overstap geen servercommando's draaien.

## Besluit
- **Commando.** `php artisan webshop:import-oud [--dry-run] [--organisatie=<slug>]` leest via `LegacySchema` en schrijft naar de drie nieuwe tabellen. Id en nummer blijven gelijk, zodat links, mails en gastlinks (`?k=` met dezelfde SHA-256) blijven werken. Er is geen hulptabel en dus geen migratie nodig.
- **Idempotent.** Een bestelling met dezelfde id wordt nooit overschreven. Een tweede run koppelt alleen wat eerder ontbrak: een klant (via `user_id`, dezelfde id als in de oude app) en een artikel per regel (op oude artikel-id, anders op code of oud nummer via `ArticleDirectory::byCodes`). Een nummer dat al bij een andere bestelling hoort wordt overgeslagen en geteld (`number_clashes`).
- **Geld.** Euro's worden hele centen (half een cent van nul af). Het oude totaal (`data.totals.total`) is leidend: het is wat de klant zag. Excl-bedrag komt uit de btw-groepen, btw is het verschil. Een regel met aantal 0 of lager wordt weggelaten (geteld). Een regel met een gebroken aantal (offerteregel in meter of uur) wordt aantal 1 met het regeltotaal en het oude aantal tussen haakjes in de naam, zodat het bedrag klopt.
- **Vormen.** `afgerond` wordt `verzonden`; `op rekening` wordt `rekening`; een bestelling zonder verzending (uit een offerte) krijgt methode `eigen`; een adres krijgt de naam van de klant en het huisnummer wordt van de straat gesplitst. Een gastbestelling houdt haar hash; staat dezelfde hash al elders of heeft de bestelling een klant, dan vervalt de hash (geteld).
- **Betalingen.** Elk Mollie-id in `data.pay` wordt een betaalpoging; de laatste draagt de uitkomst, eerdere zijn `expired`. Een open betaling wordt `expired` zonder betaallink: er loopt niets, de klant start zo nodig opnieuw.
- **Niet overgenomen.** Historie, zendingen en volgcodes, retour- en terugbetaalgegevens, dropshippingpakbon, `wholesale` en de bedrijfsnaam naast de contactnaam (die staat wel in het adres). Die horen bij latere hoofdstukken (verzenden, retouren, facturen).
- **Automatisch bij de eerste start.** `webshop:import-oud --auto` staat in de entrypoint van de migrate-container na `mail:import-oud --auto`. Hij is de laatste stap van `Takeover::STEPS` (zichtbaar in Beheer > Systeem > Overname oude app). Hij wacht tot er klanten en artikelen zijn (anders niets, geen markering), draait één keer (instelling `webshopImport` met de aantallen), meldt een fout via `Takeover::failed` en stopt de start nooit.

## Reden
Zonder bestellingen mist de klant zijn historie en kunnen retouren en facturen geen bestelling vinden. Idempotent koppelen maakt de volgorde van de overnames niet fataal. Het totaal leidend houden voorkomt dat afronding van regels het bedrag van een oude bestelling verandert.

## Gevolg
- Volgorde bij de overstap: klanten en artikelen, dan bestellingen (`docs/omzetting/cutover.md`).
- Klanten, artikelen, voorraad en inkoop lopen al automatisch (zelfde keten); deze stap komt als laatste.
