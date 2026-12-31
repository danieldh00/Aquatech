<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0630',
    title: 'Meerdere kenmerken tegelijk toevoegen',
    what: 'Bij een categorie vink je alle kenmerken aan die je nodig hebt en voeg je ze in één keer toe.',
    screens: ['/beheer/specificaties'],
    steps: [
        'Kies een categorie en klik op "Kenmerken toevoegen".',
        'Vink de kenmerken aan. Zoeken kan ook; wat je al hebt aangevinkt, blijft aangevinkt.',
        'Klik op de groene knop, bijvoorbeeld "4 kenmerken toevoegen". Ze staan onderaan de lijst, zonder "Verplicht" en "Tonen als filter".',
        'Klik op "Opslaan".',
    ],
    rights: ['artikelen.volledig'],
);
