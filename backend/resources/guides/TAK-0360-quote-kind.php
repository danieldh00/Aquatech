<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0360',
    title: 'Offerte Handel of Installatie',
    what: 'Een offerte is Handel (alleen artikelen, wordt een verkooporder) of Installatie (posten met materiaal en werk, wordt een werkorder).',
    screens: ['/offertes'],
    steps: [
        'Zet op een klantkaart "Standaard soort offerte" op Installatie en sla op.',
        'Maak een lege offerte en kies die klant: de soort staat meteen op Installatie.',
        'Wissel bovenaan de offerte tussen Handel en Installatie. Regels die niet bij Handel passen, worden eerst genoemd.',
        'Kijk in de lijst Offertes naar de kolom Soort en filter erop.',
    ],
    modules: ['offertes'],
    rights: ['offertes.bewerken', 'klanten.bewerken'],
    settings: [
        'Teksten per soort: Beheer > Modules > Offertes: teksten en tarieven.',
    ],
);
