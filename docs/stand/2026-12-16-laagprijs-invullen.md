# Onbekende inkoopprijs van een voorraadlaag invullen (Melding: TAK-0058)

1. **Wat er staat:** op het artikelscherm, blok "Inkoopprijs en voorraadlagen (FIFO)", krijgt een partij met onbekende prijs (of de beginstand) een invulveld met Opslaan. `PUT /api/stock/articles/{article}/layers/{layer}` (recht voorraad) zet de prijs op de laag en op alle kostregels die uit die laag zijn genomen; voorraadwaarde en marge-rapporten volgen. Audit `stock.layer_cost_set`.
2. **Regel als in de oude app:** een prijs die bij een ontvangst hoort ligt vast (409 `layer_price_fixed`); die verandert alleen via een leveranciersfactuur (TAK-0021).
3. **Wat nog niet:** niets bekend.
4. **Handwerk voor de eigenaar:** geen.
