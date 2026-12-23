<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0373',
    title: 'Samengesteld product',
    what: 'Een artikel dat uit andere artikelen bestaat. De prijs kan de onderdelen volgen en een bestelling reserveert de onderdelen.',
    screens: ['/artikelen/overzicht', '/artikelen/artikel'],
    steps: [
        'Maak een artikel of open er een, en zet in Basis "Samengesteld product" aan.',
        'Voeg in Samenstelling de onderdelen met aantallen toe en sla op.',
        'Kies bij de prijs "Optellen uit de onderdelen": verandert een onderdeel van prijs, dan verandert deze mee.',
        'Kies bij Mutatie boeken "Samenstellen uit onderdelen": de onderdelen gaan af, het product komt erbij.',
        'Bestel meer dan er samengesteld ligt en kijk in Gereserveerd: "onderdeel van" met de code.',
    ],
    modules: ['voorraad'],
    rights: ['artikelen.bewerken', 'artikelen.prijzen', 'voorraad.correctie'],
    settings: [
        'Onderdelen met een kostprijs en voorraad.',
    ],
);
