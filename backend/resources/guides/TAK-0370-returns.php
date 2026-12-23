<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0370',
    title: 'Retouren per soort klant',
    what: 'Particulieren en gasten vragen zelf een retour aan binnen de bedenktijd. Zakelijke klanten niet. Wij kunnen altijd een retour invoeren.',
    screens: ['/retouren', '/bestellingen', '/beheer/webshop/retouren'],
    steps: [
        'Zet de bedenktijd bij Beheer > Webshop > Retouren.',
        'Log in de webshop in als particulier met een verzonden bestelling: de retour is aan te vragen.',
        'Plaats een bestelling met "Ik bestel zakelijk" aan: in de webshop staat niets over retour.',
        'Open een verzonden bestelling in de app en klik op "Retour invoeren".',
        'Keur de retour goed en rond hem af in Retouren.',
    ],
    modules: ['webshop', 'webshop-bestellen'],
    rights: ['verkooporders.bewerken', 'verkooporders.retour', 'instellingen.bewerken'],
    settings: [
        'Een verzonden bestelling. Terugbetalen via Mollie werkt alleen met een Mollie-sleutel.',
    ],
);
