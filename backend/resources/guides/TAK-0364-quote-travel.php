<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0364',
    title: 'Reiskosten op een offerte',
    what: 'De app rekent kilometers en reistijd uit en verdeelt de kosten over de regels, zet ze op een eigen regel of rekent ze niet door.',
    screens: ['/offertes'],
    steps: [
        'Open een offerte met soort Installatie en een ingevuld werkadres.',
        'Klik in het blok Reiskosten op "Afstand opzoeken", of typ km en reistijd per bezoek zelf.',
        'Kies hoe de kosten op de offerte komen en bekijk het aandeel per regel.',
        'Kijk in "Wat de klant ziet": geen aandeel of percentage zichtbaar.',
    ],
    modules: ['offertes'],
    rights: ['offertes.bewerken'],
    settings: [
        'Vertrekadres, prijs per km en uurtarief reistijd: Beheer > Modules > Offertes: teksten en tarieven.',
        'Voor "Afstand opzoeken" een sleutel bij Beheer > Koppelingen > Reistijd en afstand. Zonder sleutel typ je de kilometers.',
    ],
);
