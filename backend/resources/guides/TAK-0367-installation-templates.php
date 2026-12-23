<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0367',
    title: 'Installatiesjablonen met keuzevelden',
    what: 'Een vaste post die per keer vraagt welk artikel je gebruikt, bijvoorbeeld welke sproeier en nozzle. De tijd volgt het gekozen artikel.',
    screens: ['/beheer/installatiesjablonen', '/offertes'],
    steps: [
        'Maak een sjabloon met "+ Sjabloon" en voeg bij Keuzes een keuze toe, met een categorie of een lijst artikelen.',
        'Kies welke keuze de tijd bepaalt en sla op.',
        'Zet het sjabloon op een offerte Installatie met "+ Uit sjabloon".',
        'Kies per rij de artikelen en voeg een rij toe met "+ Andere combinatie".',
        'Kies een artikel zonder installatietijd: je ziet "geen tijd" en de standaardtijd telt.',
    ],
    modules: ['offertes'],
    rights: ['offertes.bewerken', 'instellingen.bewerken'],
    settings: [
        'Installatietijd op het artikel, de artikelgroep of de categorie.',
        'Koppelingen "Past bij" op de artikelen; zonder koppeling tonen de andere keuzes alles.',
    ],
);
