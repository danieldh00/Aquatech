# Zending vanuit verkooporder (Melding: TAK-0034, deel 1: backend)

1. **Wat er staat:** API voor zendingen van verkooporders (of van een offerte voor een mogelijke order): aflevergegevens, soort vervoer (transporteur of eigen), status ingepland/onderweg/afgeleverd, klantmails per moment (eenmalig per geplande datum, per zending aan/uit), transportopdracht of prijsaanvraag naar een transporteur (zelfde PDF/mail als inkoop), omzetten van een beantwoorde prijsaanvraag naar de opdracht met de afgesproken prijs, en intern het vrachtbedrag en de omzet na vracht.
2. **Wat nog niet:** het scherm (volgt in deel 2), afleverbewijs uploaden, vracht in de marge van het verkooprapport.
3. **Keuzes van de bouwer:** een eigen tabel `sales_shipments` in plaats van de inkoopzending uitbreiden (andere velden, geen container/havens); transportopdrachten delen `shipment_transport_orders` (migratie 0624, `shipment_id` nullable). Zonder mailinstellingen wordt niets gelogd, zodat een latere wijziging nog kan versturen. Eigen transport: geen transportopdracht en geen trackinglink.
4. **Handwerk voor de eigenaar:** geen.
