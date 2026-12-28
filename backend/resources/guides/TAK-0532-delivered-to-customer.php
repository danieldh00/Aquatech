<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0532',
    title: 'Inkooporder: geleverd bij klant',
    what: 'Een inkooporder die de leverancier rechtstreeks bij de klant aflevert, komt nooit in het magazijn. Je rondt hem af met "Geleverd bij klant". De voorraad en de kostprijs veranderen niet.',
    screens: ['/inkooporders'],
    steps: [
        'Open een inkooporder met status Besteld en afleveradres Klant.',
        'Klik op "Geleverd bij klant" en daarna op "Ja, geleverd".',
        'De order staat op Ontvangen. In Voorraad is niets bijgeboekt.',
    ],
    modules: ['voorraad'],
    rights: ['inkoop.bewerken'],
);
