<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0672',
    title: 'Volle dozen bestellen',
    what: 'Op een inkooporder zie je het nu als een aantal geen volle doos is. Met één klik maak je er een volle doos van.',
    screens: ['/inkooporders'],
    steps: [
        'Vul bij het artikel, in het blok "Leveranciers", "Bestellen per" in. Bijvoorbeeld 20.',
        'Maak een inkooporder bij die leverancier en typ bij dat artikel een aantal, bijvoorbeeld 25.',
        'Onder het aantal staat "Gaat per 20." Klik op "Maak er 40 van" om af te ronden.',
        'Wil je toch 25 bestellen, laat het dan zo staan. Opslaan en bestellen kan gewoon.',
    ],
    modules: ['voorraad'],
    rights: ['inkoop.bewerken'],
);
