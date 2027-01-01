<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0659',
    title: 'Track & trace op elke inkooporder',
    what: 'Ook een inkooporder voor de eigen voorraad heeft nu track & trace en een link voor de leverancier. In de lijst zie je hoe ver elke levering is.',
    screens: ['/inkooporders'],
    steps: [
        'Maak een inkooporder zonder klantorder en bestel hem.',
        'Voeg bij "Track & trace" een pakket toe, of laat de leverancier dat doen met de link uit de mail.',
        'Ga terug naar de lijst: in de kolom "Track & trace" staan de status en de verwachte dag.',
        'Is het pakket aangekomen, boek dan de ontvangst. De voorraad verandert niet vanzelf.',
    ],
    rights: ['inkoop.bewerken'],
);
