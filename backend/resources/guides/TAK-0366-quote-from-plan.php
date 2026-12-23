<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0366',
    title: 'Offerte uit een beregeningsplan',
    what: 'Materiaal en werk van een plan komen in "Nog in te delen". Je plaatst ze zelf onder een post; pas dan tellen ze mee.',
    screens: ['/offertes', '/plannen'],
    steps: [
        'Klik in Offertes op "Nieuwe offerte uit plan" en kies een goedgekeurd plan.',
        'Vink in "Nog in te delen" regels aan en plaats ze onder een groepsregel, of klik op "Voorstel indelen".',
        'Verander het plan en klik op de offerte op "Bijwerken uit plan": alleen de verschillen komen over.',
        'Geef akkoord en maak de werkorder: de tekening staat erop.',
    ],
    modules: ['offertes', 'beregening', 'plannen', 'werkorders'],
    rights: ['offertes.bewerken', 'plannen.bewerken', 'werkorders.bewerken'],
    settings: [
        'Een goedgekeurd plan met een stuklijst.',
    ],
);
