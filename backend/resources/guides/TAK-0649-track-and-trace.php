<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0649',
    title: 'Pakketten volgen bij DHL',
    what: 'Je plakt de link van de vervoerder op een inkooporder. Bij DHL halen we de status elk uur zelf op. Bij andere vervoerders zet je hem met de hand.',
    screens: ['/inkooporders', '/beheer/koppelingen/track-trace'],
    steps: [
        'Open een bestelde inkooporder en klik bij "Track & trace" op "+ Pakket toevoegen".',
        'Plak de hele link. Het volgnummer en de vervoerder halen we eruit; lukt dat niet, dan vragen we ze.',
        'Is het DHL in Nederland (nummers als JVGL… en 3S…), dan komen de status en de verwachte dag vanzelf, zonder sleutel.',
        'Voor DHL Express en DHL in andere landen: open "Beheer > Koppelingen > Track & trace", volg de stappen voor de gratis sleutel van DHL en klik op "Opslaan en testen".',
        'Bij DPD, BRT en andere vervoerders: open de link, klik op "Wijzigen" en zet de status en de datum zelf. Wat je zelf zet, gaat voor.',
        'Hoort de order bij een klantorder, open dan de bestelling in de webshop: bij "Levering" staan de verwachte dag en de stappen, zonder nummer of link.',
        'Gaat er iets mis met een pakket, dan staat de order bij de openstaande taken.',
    ],
    rights: ['inkoop.bewerken'],
    settings: ['Servertaak 050 op apps01 is uitgevoerd. Zonder die taak mag de server DHL niet bereiken.'],
);
