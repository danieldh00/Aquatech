---
titel: Artikelscherm, terugzetten van artikelen en openbare tekeningen
---

## Nieuws

- Een voorraadmutatie of inkoopprijs op het artikelscherm kan niet meer dubbel geboekt worden door twee keer te klikken, en wat je in het bewerkformulier typt blijft staan als je daarna een mutatie boekt. [voorraad]
- Een artikel dat uit een back-up wordt teruggezet krijgt zijn oude nummers en PDF's weer terug. [voorraad]
- Een openbaar ingediende tekening waar al mee gewerkt is (bewerkt, of er is een offerte verstuurd) wordt niet meer na 60 dagen opgeruimd. [beheer]

## Changelog

- FU-18: mutatie en inkoopprijs met `Idempotency-Key` en uitgezette knop; het bewerkformulier wordt alleen herladen als er geen niet-opgeslagen invoer is (verkoop- en inkoopprijs blijven actueel).
- FU-22: `item_aliases` en `item_documents` als onderliggende rijen van een artikel bij Terugzetten uit back-up; een test legt de lijst naast wat `stock.removeRow` wist.
- FU-23: `purgeStaleDrawings` slaat tekeningen over die na indienen zijn gewijzigd of waarvan de aanvrager een niet-concept offerte heeft.
