---
titel: Orderpicken en voorraad tellen betrouwbaarder
---

## Nieuws
- [voorraad.inzien] Tel je via Voorraad boeken, Mutatie boeken of Excel, dan telt AquaTech nu ook mee wat al uit het schap is voor een werkorder of een order in picking. Dat materiaal wordt later niet nog een keer afgeboekt.
- [voorraad.inzien] Voorraad boeken bewaart je ingevulde aantallen als je een categorie of leverancier erbij kiest, en vraagt iets voordat ingevulde aantallen verdwijnen.
- [magazijn.inzien] In Orderpick zie je welke collega een bestelling aan het picken is. Overnemen kan, na een vraag.
- [magazijn.inzien] Je voortgang bij het picken blijft een dag bewaard, ook als de pagina opnieuw laadt. De camera werkt nu ook op een iPhone bij het picken.
- [magazijn.inzien] Bij Ontvangen en Tellen typ je aantallen zoals overal: 1.250 is duizend tweehonderdvijftig en 1,5 is anderhalf.
- [magazijn.inzien] Een GO!-label maak je nu ook nog na Order gepickt, en elke deellevering krijgt haar eigen label.

## Changelog
Melding: TAK-0530 en TAK-0548 (auditbevindingen).
- Tellen buiten het telscherm (Voorraad boeken, Mutatie boeken, Excel-telling, 'Voorraad klopte niet') telt mee wat uit het schap is maar nog niet is afgeboekt (`ShelfGoods`). De controle en de mutatie noemen de werkorder of order.
- Een regel die na het tellen al is gecorrigeerd, wordt bij het afsluiten van de telling niet nog een keer geboekt.
- Order gepickt weigert bij een open bijfactuur (een gecrediteerde bijfactuur telt niet als open) en bij een order die een collega pickt, tenzij die bewust wordt overgenomen.
- GO!: label per levering, ook na Order gepickt; de vragen over te groot en opnieuw aanmelden werken op de telefoon; op de pc eerst de zendingseenheden opslaan.
- DPD: na een verloren antwoord vraagt AquaTech eerst om een controle in het DPD-portaal, zodat er geen tweede betaald pakket komt.
- Ontvangen zonder inkooporder: gescand tijdens het boeken blijft staan, en een verloren antwoord leidt niet meer tot dubbel boeken.
- Tellen op de telefoon: een traag antwoord wist niet meer wat je bij een ander artikel typt.
