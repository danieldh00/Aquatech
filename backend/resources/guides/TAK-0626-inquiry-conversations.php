<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0626',
    title: 'Een aanvraag beantwoorden vanuit de Hub',
    what: 'Je antwoordt de klant in de Hub en ziet het hele gesprek bij de aanvraag. De klant krijgt en stuurt gewone mail.',
    screens: ['/aanvragen/aquatechservice', '/aanvragen/aquatechshop', '/beheer/koppelingen/websites'],
    steps: [
        'Eenmalig, op de echte Hub: open Beheer > Koppelingen > Websites, klik bij de postvakken op "Automatisch inrichten met Microsoft" en log in als Globale beheerder.',
        'Open een aanvraag bij Aanvragen en typ je antwoord onder het gesprek. De aanhef en je naam staan er al.',
        'Klik op Versturen: de aanvraag staat dan op Wacht op klant. Met "Versturen en afhandelen" sluit je hem meteen.',
        'Antwoordt de klant, dan staat dat binnen een paar minuten in het gesprek en gaat de aanvraag weer open.',
        'Op een testomgeving staat versturen uit. Je ziet daar waarom.',
    ],
    rights: ['klanten.bewerken', 'beheer'],
);
