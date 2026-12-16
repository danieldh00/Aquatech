# Mobiele app deel 6: logboek op de pc (Melding: TAK-0036)

1. **Wat er staat:** Inkooporder op de pc: kaart *Datums en logboek* (datums Bevestigd/Gereed/Verzonden/Aankomst, mijlpaal, foto's van pakbon/CMR/schade, logboek met oude datum). Leverancier (bewerkvenster): *Logboek* met de regels van al zijn inkooporders en gesprekken op de leverancier zelf; elke regel linkt naar zijn order. Nieuwe leesroute `GET /api/purchasing/suppliers/{id}/logbook` (recht voorraad).
2. **Wat nog niet:** wijzigen gebeurt alleen in de app (statusknoppen, datums, gesprek, foto). Zie de handoff voor de rest van de app.
3. **Keuzes van de bouwer:** de tijdlijn van een order lezen vraagt nu alleen voorraad (het pc-scherm toont hem); schrijven blijft `pwa.inkoop`. Eén gedeeld lijstonderdeel (`PurchaseLogbookList.vue`) voor app en pc.
4. **Handwerk voor de eigenaar:** geen.
