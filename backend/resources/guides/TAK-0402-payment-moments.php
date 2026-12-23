<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0402',
    title: 'Betaalmomenten per offerte',
    what: 'Je verdeelt een offerte in termijnen, bijvoorbeeld 40-25-35. Na akkoord gaat het eerste betaalverzoek vanzelf naar de klant; de volgende termijnen staan op hun moment als concept klaar. De klant ziet het schema niet op de offerte.',
    screens: ['/offertes', '/beheer/betaalschemas'],
    steps: [
        'Ga naar Beheer > Offertes: betaalschema\'s, kies bij Installatie het schema "Installatie 40-25-35" en klik op "Opslaan".',
        'Maak een nieuwe offerte, kies "Installatie" en voeg een regel toe. Onderaan bij "Betaalmomenten" staan de termijnen met hun bedrag. Pas ze aan als je wilt; samen moeten ze 100% zijn.',
        'Vul je eigen e-mailadres in bij de klant en zet de status op "Akkoord". Het eerste betaalverzoek komt binnen met de factuur als bijlage.',
        'Open de werkorder van de offerte, zet de status op "In uitvoering" en sla op. Binnen een uur staat termijn 2 als conceptfactuur klaar. Met "Factuur klaarzetten" op de offerte kan het meteen.',
        'Maak de conceptfactuur definitief en verstuur hem. Klik op "Betaald" en kijk op de offerte: de termijn staat op "Betaald".',
        'Zet de werkorder op "Gereed". De eindfactuur staat klaar, met de termijnen eraf.',
        'De teksten van het betaalverzoek en de herinnering pas je aan bij Beheer > Mail-opmaak.',
    ],
    modules: ['offertes', 'facturen', 'werkorders', 'aanbetaling-automatisch'],
    rights: ['offertes.bewerken', 'facturen.bewerken', 'werkorders.bewerken', 'instellingen.bewerken'],
    settings: ['Microsoft 365 voor de mail is gekoppeld.', 'De IBAN van het bedrijf is ingevuld.'],
);
