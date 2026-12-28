<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0541',
    title: 'Offertes opvolgen',
    what: 'Je ziet welke offertes verlopen of blijven liggen, en je werkt ze bij zonder ze opnieuw te maken.',
    screens: ['/offertes'],
    steps: [
        'Kies in de lijst bij status "Verloopt binnen 7 dagen", "Verlopen" of "Akkoord, nog niets mee gedaan".',
        'Vink offertes aan en klik "Geldigheid verlengen". Al beantwoorde offertes worden overgeslagen.',
        'Open een concept van een tijd geleden. Zijn artikelprijzen gewijzigd, dan staat bovenaan "Prijzen bijwerken".',
        'Verwijder een regel en klik "Ongedaan maken" om hem terug te zetten.',
        'Bij een verstuurde offerte zie je in "Digitale offerte" de laatste en de volgende herinnering. Met het vinkje zet je ze voor deze offerte uit.',
        'Een klant met een verlopen offerte kan via de link een nieuwe aanvragen. Je krijgt een mail en een taak op het dashboard.',
    ],
    modules: ['offertes'],
    rights: ['offertes.bewerken'],
);
