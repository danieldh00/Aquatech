# Gerelateerde artikelen in de shop-API (Melding: TAK-0061, deel 1)

1. **Wat er staat:** `GET /api/shop/catalogue` geeft per artikel `related` (handmatige "Past bij", gekozen volgorde, max 8) en `bought_together` (vaak samen besteld: zelfde bestelling, niet geannuleerd, minstens 3 bestellingen, max 4, 1 uur in de cache). Alleen gepubliceerde artikelen. Met de module `gerelateerde-artikelen` uit zijn beide lijsten leeg. Vaste aantal queries (`RelatedForShop`). Geen migratie.
2. **Wat nog niet:** AI-ronde die "Past bij" voorstelt (met `relatedAiDailyItems`); de shop (Node) moet de twee velden nog tonen op de productpagina.
3. **Keuzes van de bouwer:** samen-besteld op de fly berekend en gecachet in plaats van een eigen tabel (geen migratie, ververst zichzelf elk uur).
4. **Handwerk voor de eigenaar:** geen.
