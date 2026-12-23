<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0361',
    title: 'Installatieposten op een offerte',
    what: 'De klant ziet één regel met één bedrag. Het materiaal, de uren en de notities erachter zijn alleen voor ons. Met een schakelaar ziet de klant ook de inhoud, zonder prijzen.',
    screens: ['/offertes'],
    steps: [
        'Open een offerte met soort Installatie en klik op "+ Post".',
        'Vul de naam in en voeg materiaal toe met "+ Uit voorraad" en uren met "+ Uren".',
        'Bekijk per regel het bedrag, de arbeid en het totaal.',
        'Zet "Inhoud tonen aan klant" aan en kijk in "Wat de klant ziet": aantal en naam, geen prijzen of uren.',
        'Pas de verwachte uren aan: de reden kun je erbij zetten, het bedrag volgt.',
    ],
    modules: ['offertes'],
    rights: ['offertes.bewerken'],
    settings: [
        'Uurtarief hoofdmonteur ingevuld bij Beheer > Modules > Offertes: teksten en tarieven.',
        'Artikelen met een installatietijd; zonder tijd telt een artikel als "geen tijd".',
    ],
);
