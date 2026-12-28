<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0540',
    title: 'Facturen op tijd betaald',
    what: 'Je ziet welke facturen de klant nog niet heeft, zet meerdere facturen tegelijk op betaald en pauzeert de herinneringen van één factuur. Een mail die niet aankwam, verstuur je opnieuw vanaf het overzicht.',
    screens: ['/facturen'],
    steps: [
        'Kies bij Status "Nog niet verstuurd". Deze facturen krijgen geen herinnering.',
        'Vink een paar openstaande facturen aan, klik op "Betaald op …", kies de datum en klik op "Op betaald zetten".',
        'Open een openstaande factuur. Vink "Op papier aan de klant gegeven" aan als je hem niet mailt.',
        'Vul bij "Geen herinnering tot" een datum in en klik op "Vastleggen". Tot die datum gaat er geen herinnering uit.',
        'Kwam een mail niet aan, dan staat hij op het overzicht bij Openstaande taken met de knop "Opnieuw versturen".',
    ],
    modules: ['facturen'],
    rights: ['facturen.bewerken'],
);
