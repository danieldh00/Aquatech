<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0546',
    title: 'Makkelijker bestellen in de webshop',
    what: 'Klanten bestellen zonder steeds van pagina te wisselen en zien aanbiedingen al in de lijst.',
    screens: ['/beheer/webshop/inhoud'],
    steps: [
        'Open de webshop en klik bij een product op "In winkelwagen". Je blijft op de pagina, het getal bij de winkelwagen gaat omhoog.',
        'Open een categorie, vul een prijs en een specificatie in en klik één keer op "Filter".',
        'Zet op een artikel een actieprijs met een einddatum. De productkaart toont de oude prijs en de laatste dag.',
        'Bekijk op de startpagina "Meest verkocht": dat zijn de meest bestelde artikelen die op voorraad liggen.',
        'Open een bestelling in de webshop en klik "Vraag over deze bestelling". Het bestelnummer is al ingevuld.',
        'Klik op een productpagina op "Bewerken in beheer" om dat artikel te openen.',
    ],
    modules: ['webshop'],
    rights: ['beheer'],
);
