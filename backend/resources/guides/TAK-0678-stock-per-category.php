<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0678',
    title: 'Voorraadwaarde per categorie',
    what: 'Op Voorraad kies je een categorie en zie je de waarde van precies die artikelen.',
    screens: ['/artikelen/voorraad'],
    steps: [
        'Kies een categorie naast het zoekveld. Onderliggende categorieën en subartikelen tellen mee.',
        'De tegel "Waarde inkoop" noemt wat er geteld is: alle voorraad, de gekozen categorie of je selectie.',
        'Zoek op een code of naam om de waarde van één artikel te zien.',
        'Klik op "Exporteer naar Excel" voor dezelfde artikelen met een totaalregel.',
    ],
    modules: ['voorraad'],
    rights: ['voorraad.inzien'],
);
