<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0406',
    title: 'Mailteksten per soort en taal',
    what: 'Meer mails zijn zelf aan te passen, met een eigen tekst per soort of taal: opvolging, bevestiging na akkoord, afspraak en inkooporder. Leeg is de standaardtekst.',
    screens: ['/beheer/mailopmaak'],
    steps: [
        'Open Mailteksten, kies de afspraakmail en verander de Nederlandse tekst.',
        'Open op een werkorder het venster om de afspraak te mailen: je tekst staat klaar.',
        'Geef de bevestiging na akkoord een eigen tekst voor Installatie; Handel blijft gelijk.',
        'Maak een tekst leeg en sla op: de standaardtekst is terug.',
    ],
    modules: ['offertes', 'werkorders'],
    rights: ['instellingen.bewerken', 'werkorders.bewerken'],
    settings: [
        'Verstuur alleen naar je eigen adres of een testklant.',
    ],
);
