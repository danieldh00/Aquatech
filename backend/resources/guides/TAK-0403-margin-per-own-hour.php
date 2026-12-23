<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0403',
    title: 'Marge per eigen uur',
    what: 'Resultaat per project toont wat een project per eigen gewerkt uur oplevert, per project en gemiddeld, ook in de Excel.',
    screens: ['/werkorders/resultaten'],
    steps: [
        'Kies bij "Eigen uren van" de medewerker om wie het gaat.',
        'Kies een periode met afgeronde werkorders en lees de kolom "Marge per eigen uur".',
        'Een project zonder eigen uren toont een streepje en telt niet mee in het gemiddelde.',
        'Klik op "Exporteer naar Excel" en vergelijk de kolom.',
    ],
    modules: ['werkorders', 'nacalculatie'],
    rights: ['gegevens.nacalculatie'],
    settings: [
        'Een werkorder met status Gereed en geboekte uren van die medewerker.',
        '"Kostprijs per uur": Beheer > Modules > Offertes: teksten en tarieven.',
    ],
);
