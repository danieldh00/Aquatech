<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0676',
    title: 'Drie codes van een artikel, overal met dezelfde naam',
    what: 'Een artikel heeft één EAN-code (streepjescode), één Fabrikantcode en per leverancier een eigen Leverancierscode. Zo heten ze nu op de schermen en in de Excel-bestanden.',
    screens: ['/artikelen/import-export'],
    steps: [
        'Open een artikel. De EAN-code staat bij de gegevens, de Leverancierscode staat per leverancier in het blok "Leveranciers".',
        'De Fabrikantcode vul je in bij "Subartikelen" of in het Excel-bestand van de artikelen.',
        'Lees je een prijslijst in? Noem de kolom met de code van de leverancier dan "Leverancierscode". Een kolom "Fabrikantcode" wordt daar niet gelezen.',
    ],
    rights: ['artikelen.inzien'],
);
