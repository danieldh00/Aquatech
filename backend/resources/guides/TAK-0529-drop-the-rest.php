<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0529',
    title: 'Bestelling: de rest laten vervallen',
    what: 'Een bestelling die deels is verzonden en niet verder geleverd wordt, sluit je in één keer af. De reservering komt vrij en wat al betaald was, gaat terug naar de klant.',
    screens: ['/bestellingen'],
    steps: [
        'Open een bestelling waarvan een deel is verzonden.',
        'Klik bij "Status" op "Rest laten vervallen". Het venster toont wat er niet meer geleverd wordt.',
        'Bevestig. De melding zegt hoeveel er wordt terugbetaald en of je zelf nog iets moet overmaken.',
        'Bij een betaalde bestelling heb je ook het recht om terug te betalen nodig.',
    ],
    modules: ['webshop'],
    rights: ['verkooporders.volledig'],
);
