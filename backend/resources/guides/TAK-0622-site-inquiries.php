<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0622',
    title: 'Aanvragen van een website laten binnenkomen',
    what: 'Een website kan aanvragen van bezoekers doorsturen naar de Hub, met adres en foto. Daarvoor krijgt elke website een eigen token.',
    screens: ['/beheer/koppelingen/websites', '/aanvragen/aquatechservice'],
    steps: [
        'Open Beheer > Koppelingen > Websites en klik bij Aquatechservice op "Token aanmaken".',
        'Klik op Kopiëren. Het token staat er maar één keer; vervangen kan altijd.',
        'Plak het adres en het token in het beheer van aquatechservice.nl, bij Instellingen.',
        'Verstuur een proefaanvraag via het contactformulier van die website.',
        'Open Aanvragen > Aquatechservice. De aanvraag staat binnen een minuut in de lijst, met het adres en de foto erbij.',
    ],
    rights: ['beheer', 'klanten.inzien'],
);
