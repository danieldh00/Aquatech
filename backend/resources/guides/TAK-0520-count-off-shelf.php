<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0520',
    title: 'Telling met materiaal dat al bij een werkorder of order ligt',
    what: 'Materiaal van een lopende werkorder of een order in picking ligt niet meer in het schap, maar is nog niet afgeboekt. De telling ziet dat nu en boekt het niet als verschil af.',
    screens: ['/artikelen/telling'],
    steps: [
        'Registreer op een werkorder 4 stuks van een artikel waarvan er 10 op voorraad zijn. Maak de nacalculatie nog niet definitief.',
        'Start een tussentijdse telling en tel 6 stuks van dat artikel. In de kolom "Uit schap" staat 4 met het nummer van de werkorder en het verschil is 0.',
        'Sluit de telling af. De voorraad blijft 10.',
        'Zet de werkorder op Gereed en maak de nacalculatie definitief. De voorraad is nu 6, net als in het schap.',
    ],
    modules: ['voorraadtelling', 'werkorders'],
    rights: ['voorraad.correctie', 'werkorders.bewerken'],
);
