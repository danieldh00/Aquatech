# Backorders in Mijn bestellingen van de shop (Melding: TAK-0087)

1. **Wat er staat:** de Node-shop (storefront, mag nog) toont in Mijn bestellingen het blok Openstaande backorders (bestelling, artikel, aantal, verwachte datum of "Levertijd volgt") en op de bestelpagina het blok Levering (per regel besteld/geleverd/in backorder, status "Deels in backorder", zendingen met volgcode). Alles uit de bestaande API (`shop/customers/{id}/backorders` en `fulfilment` bij de bestelling); geen nieuwe endpoints.
2. **Wat nog niet:** kolom Gefactureerd en factuur-/pakbondownloads per bestelling in de historie (aanvraag: "lines first, downloads later"); in de nieuwe Vue-shop volgt dit met de verhuizing van de storefront.
3. **Keuzes van de bouwer:** de aanvraag vroeg mockupopties; die zijn niet gemaakt omdat het twee gewone tabellen in de bestaande shopstijl zijn (geen nieuw scherm). Backorders als blok boven de historie, geen aparte pagina, zodat de klant niets extra hoeft te openen.
4. **Handwerk voor de eigenaar:** geen.
