<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0638',
    title: 'Eerst de belangrijkste specificaties',
    what: 'Een productpagina toont eerst de bovenste 8 specificaties. De rest staat achter de knop "Toon alle specificaties". Met de volgorde per categorie bepaal je wat bovenaan staat.',
    screens: ['/beheer/specificaties'],
    steps: [
        'Kies een categorie en sleep de belangrijkste kenmerken naar boven. Klik op "Opslaan".',
        'Open in de webshop een product uit die categorie met meer dan 8 specificaties. Je ziet de bovenste 8, in jouw volgorde.',
        'Klik op "Toon alle specificaties": de rest klapt open. Met "Toon minder" klapt de lijst weer dicht.',
    ],
    modules: ['webshop', 'voorraad'],
    rights: ['artikelen.volledig'],
);
