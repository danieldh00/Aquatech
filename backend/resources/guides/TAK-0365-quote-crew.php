<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0365',
    title: 'Ploeg op offerte en werkorder',
    what: 'Wie het werk echt doet en wat dat ons kost. De ploeg verandert de dagen, de kosten en de marge, nooit de prijs voor de klant.',
    screens: ['/offertes', '/werkorders'],
    steps: [
        'Open een offerte met soort Installatie en ga naar het blok Ploeg.',
        'Voeg een hulp toe met "+ Hulp" of een bedrijf met "+ Bedrijf inhuren".',
        'Controleer dat dagen en marge veranderen en het totaal voor de klant gelijk blijft.',
        'Maak van de offerte met akkoord een werkorder en kijk naar "Ploeg per dag".',
    ],
    modules: ['offertes', 'werkorders', 'nacalculatie'],
    rights: ['offertes.bewerken', 'werkorders.bewerken', 'gegevens.nacalculatie'],
    settings: [
        'Hulpen met kosten per uur en tempo, en "Kostprijs per uur": Beheer > Modules > Offertes: teksten en tarieven.',
    ],
);
