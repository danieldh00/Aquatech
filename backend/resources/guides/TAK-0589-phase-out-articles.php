<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0589',
    title: 'Uitlopende artikelen',
    what: 'Een uitlopend artikel verkoop je tot het op is. Het wordt niet meer bijbesteld en gaat daarna vanzelf naar het archief.',
    screens: ['/artikelen/overzicht'],
    steps: [
        'Open een artikel met voorraad, vink in het blok "Basis" "Uitlopend" aan en sla op. Bij een artikelgroep doe je dit per subartikel.',
        'Meerdere artikelen tegelijk: kies ze in de lijst, klik op "Bulk bewerken" en zet "Uitlopend" op "Aan".',
        'Bekijk het artikel in de webshop: achter de voorraad staat "Uitlopend". Meer bestellen dan er ligt kan niet, ook niet bij "Nieuwe bestelling".',
        'Boek de voorraad naar 0. Staat er niets meer open voor een klant, dan staat het artikel meteen in het archief en is het weg uit de webshop.',
        'Boek er weer 1 bij. Het artikel komt vanzelf terug en is nog steeds uitlopend.',
        'Zoek ze terug met het filter "Alleen uitlopend" in de lijst. Zet het vinkje uit om er weer een gewoon artikel van te maken.',
    ],
    modules: ['webshop', 'voorraad'],
    rights: ['artikelen.volledig', 'voorraad.correctie'],
);
