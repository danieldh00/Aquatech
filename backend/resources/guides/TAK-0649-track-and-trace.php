<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0649',
    title: 'Track & trace van leveranciers',
    what: 'Je plakt de link van de vervoerder bij een klantorder. De klant ziet bij zijn bestelling alleen hoe ver de levering is en wanneer die komt.',
    screens: ['/inkooporders', '/beheer/koppelingen/track-trace'],
    steps: [
        'Eenmalig: open "Beheer > Koppelingen > Track & trace", volg de stappen voor een gratis sleutel van 17TRACK en klik op "Opslaan en testen". Zonder sleutel zet je de status zelf.',
        'Open een inkooporder bij een klantorder die is besteld en klik bij "Track & trace" op "+ Pakket toevoegen".',
        'Plak de hele link. Het volgnummer en de vervoerder halen we eruit; lukt dat niet, dan vragen we ze.',
        'Elk uur halen we de status op. Met "Wijzigen" zet je zelf een status of datum; die gaat voor.',
        'Open de bestelling in de webshop: bij "Levering" staan de verwachte dag en de stappen, zonder vervoerder, nummer of link.',
        'Gaat er iets mis met een pakket, dan staat de order bij de openstaande taken.',
    ],
    rights: ['inkoop.bewerken'],
);
