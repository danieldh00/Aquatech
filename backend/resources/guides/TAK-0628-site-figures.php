<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0628',
    title: 'Cijfers van aquatechservice.nl bekijken',
    what: 'Je ziet in de Hub hoeveel mensen de website bezoeken, wat dat oplevert en waarop ze jullie in Google vinden.',
    screens: ['/websitecijfers'],
    steps: [
        'Open in het menu Aquatechservice > Websitecijfers.',
        'Kies bovenaan de periode. Onder elk getal staat hoeveel het in de periode ervoor was.',
        'Bij "Waar bezoekers vandaan komen" zie je welke herkomst ook echt aanvragen oplevert.',
        'Onder "In Google" staan de zoekopdrachten waarop mensen de website vinden.',
    ],
    rights: ['rapportages.inzien'],
);
