<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0457',
    title: 'Pagina\'s van de webshop live bewerken',
    what: 'De startpagina en alle pagina\'s van de webshop bouw je op de echte pagina: blokken slepen, op de pagina typen en direct zien hoe het wordt. Bezoekers zien niets tot je op "Publiceren" klikt.',
    screens: ['/beheer/webshop/inhoud', '/beheer/webshop/inhoud/bewerken'],
    steps: [
        'Ga naar Beheer > Webshop-inhoud en klik op "Startpagina bewerken".',
        'Sleep links een blok naar de pagina. De groene lijn laat zien waar het komt. Klikken kan ook, en met een groene plus voeg je op die plek een blok toe.',
        'Klik op een tekst op de pagina en typ. Selecteer tekst in een tekstblok om hem vet te maken of een link te geven.',
        'Klik op een blok: in het balkje erboven verplaats, kopieer of verwijder je het. Links bij "Instellingen" staan de velden, de achtergrond, de ruimte en of het blok op pc en telefoon te zien is.',
        'Sleep het blok "Witruimte" naar een plek die meer lucht nodig heeft, ook onder het laatste blok, en kies links de hoogte.',
        'Kies bij het blok "Artikelen" een artikel door op de naam te zoeken.',
        'Bekijk bovenin de pagina op pc, tablet en telefoon, en klik op "Voorbeeld". Met de pijlen maak je iets ongedaan.',
        'Klik op "Publiceren" en open de webshop: de pagina is gelijk aan het voorbeeld.',
        'Kies bovenin een andere pagina, of maak er een bij "Kennisbank & pagina\'s". Op een telefoon staan de knoppen onderin.',
    ],
    modules: ['webshop'],
    rights: ['webshop.bewerken', 'webshop.publiceren'],
);
