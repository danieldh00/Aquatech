# Bestelling achteraf wijzigen door medewerker (TAK-0041, deel 1)

## Wat er staat
- Op een openstaande bestelling (Verkoop > Bestellingen > bestelling) staat het blok "Bestelling wijzigen": artikel toevoegen (prijs van de klant), aantal wijzigen, regel verwijderen. Eén keer opslaan; totalen en voorraadreservering (en dus backorder) worden bijgewerkt.
- Zodra het picken is begonnen (pakbon geprint of er is een zending) kunnen alleen nog artikelen worden toegevoegd.
- Elke wijziging komt in een logboek op de bestelling (wie, wanneer, wat, totaal voor en na) en in het audit-log. Het vinkje "Bevestiging mailen naar klant" (standaard aan) stuurt de bijgewerkte orderbevestiging.
- Schakelaar "Wijzigen door klant toegestaan" per bestelling (kolom opgeslagen, door de klantkant in deel 3 gebruikt).
- Migratie 0613: `web_orders.customer_edit_allowed`, tabel `web_order_changes`, `web_order_lines.added_by_change_id`.

## Wat nog niet
- Betaalde bestelling wijzigen en bijfactuur (IBAN, referentie, EPC-QR) met link naar de bestelling: deel 2. Tot die tijd geeft een betaalde bestelling "order_paid".
- Toevoegen na verzending/facturering (bestelling heropenen, nalevering of afhalen kiezen): deel 2.
- Klant wijzigt zelf in Mijn account: deel 3. Blokkade picken bij open bijfactuur hoort bij TAK-0042 ("In picking" status bestaat nog niet; nu geldt pakbon geprint of zending als picken begonnen).

## Keuzes van de bouwer
- "Picken begonnen" is nu `packing_slip_printed_at` of een bestaande zending, in afwachting van TAK-0042.
- Een toegevoegd artikel krijgt altijd een eigen regel (geen samenvoegen met een bestaande regel met dezelfde code).

## Handwerk voor de eigenaar
Geen.
