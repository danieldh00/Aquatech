<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0634',
    title: 'Meer afbeeldingen bij een artikel',
    what: 'Een artikel kan meer afbeeldingen hebben. De hoofdfoto staat in de webshop overal vooraan, de andere staan op de productpagina.',
    screens: ['/artikelen/artikel'],
    steps: [
        'Open een artikel en klap "Afbeelding en PDF\'s" open.',
        'Klik op "+ Afbeeldingen toevoegen" en kies een of meer foto\'s. Wat er al staat, blijft staan.',
        'Klik onder een foto op "Maak hoofdfoto", of sleep de foto\'s in de goede volgorde.',
        'Een subartikel zonder eigen foto\'s toont vanzelf die van het hoofdproduct.',
    ],
    rights: ['artikelen.bewerken'],
);
