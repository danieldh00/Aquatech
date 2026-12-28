<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0538',
    title: 'Telling afsluiten: zien wat "Tellen als 0" afboekt',
    what: 'Het venster "Telling afsluiten" toont hoeveel niet-getelde regels nog voorraad hebben, wat die samen waard zijn en welke tien de grootste zijn.',
    screens: ['/artikelen/telling'],
    steps: [
        'Start een tussentijdse telling en tel een paar regels, maar niet alles.',
        'Open de telling en klik op "Afsluiten".',
        'Onder "regels niet geteld" staat hoeveel regels nog voorraad hebben, met de grootste erbij. Die voorraad gaat eraf als je "Tellen als 0" kiest.',
        'Staat er iets tussen dat wel in het magazijn ligt? Klik op "Annuleren" en tel het alsnog.',
    ],
    modules: ['voorraadtelling'],
    rights: ['voorraad.correctie'],
);
