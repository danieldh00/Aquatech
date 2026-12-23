<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0371',
    title: 'Op rekening betalen per klant',
    what: 'Op rekening staat standaard uit. De Beheerder zet het per klant aan, met een maximum als dat nodig is.',
    screens: ['/klanten', '/bestellingen/nieuw'],
    steps: [
        'Open een klantkaart en ga naar de kaart "Op rekening".',
        'Zet "Op rekening betalen toestaan" aan, vul zo nodig een maximum in en sla op.',
        'Maak een bestelling voor deze klant: het formulier zegt dat hij op rekening gaat.',
        'Kies een klant zonder deze toestemming: de bestelling moet vooraf betaald worden.',
        'Ga over het maximum heen: ook dan is het vooraf betalen, met de reden erbij.',
    ],
    modules: ['webshop'],
    rights: ['klanten.bewerken', 'verkooporders.bewerken', 'beheer'],
    settings: [
        'Betaaltermijn op de klantkaart.',
    ],
);
