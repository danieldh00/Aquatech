# Inkoopprijs met ingangsdatum en geschiedenis (Melding: TAK-0065)

1. **Wat er staat:** kaart *Inkoopprijs met ingangsdatum* op het artikel: leverancier (al gekoppeld), prijs excl. btw en datum. Vandaag of eerder = direct (leverancierskoppeling, `supplier_prices`, artikelprijs bij de voorkeursleverancier, verkoopprijs via de prijsfactor); later = klaargezet in `supplier_price_changes` en uur-ronde `applyDueChanges`. Geschiedenis in nieuwe tabel `supplier_price_history` (migratie 0610), gevuld door elke doorgevoerde prijs, ook uit prijslijsten.
2. **Wat nog niet:** prijzen van vóór de migratie staan niet in de geschiedenis; bruto en korting zitten wel in de API maar niet in het formulier.
3. **Keuzes van de bouwer:** leverancier moet al aan het artikel gekoppeld zijn; per artikel en leverancier één wachtende prijs (een nieuwere vervangt hem).
4. **Handwerk voor de eigenaar:** geen.
