<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0632',
    title: 'Uitleg voor de klant bij een kenmerk',
    what: 'Klanten zien in de webshop een "?" achter een kenmerk, met jouw uitleg erachter.',
    screens: ['/beheer/specificaties'],
    steps: [
        'Klik in het blok "Alle kenmerken" bij een kenmerk op "Wijzigen".',
        'Vul bij "Uitleg voor de klant" in wat het kenmerk betekent en klik op "Opslaan".',
        'In de webshop staat nu een "?" achter het kenmerk, op elk product en bij het filter. Dit kan een minuut duren.',
        'Maak het veld leeg om de "?" weer weg te halen.',
    ],
    rights: ['artikelen.volledig'],
);
