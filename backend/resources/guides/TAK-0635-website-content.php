<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0635',
    title: 'De website aquatechservice.nl bijwerken',
    what: 'Je past teksten en foto\'s van de website aan in de Hub, en maakt pagina\'s met de paginabouwer.',
    screens: ['/website'],
    steps: [
        'Open in het menu Aquatechservice > Website en kies Pagina\'s, Diensten, Projecten, Stappen of Reviews.',
        'Klik op een regel, pas de tekst of foto aan en klik op Opslaan. Bezoekers zien het meteen.',
        'Bij een pagina kun je ook op "Bewerken in paginabouwer" klikken. Sleep blokken naar de pagina en typ in de tekst zelf.',
        'De paginabouwer bewaart een concept. Bezoekers zien het pas na Publiceren, en je kunt altijd terug naar de gewone pagina.',
    ],
    rights: ['website.inzien'],
);
