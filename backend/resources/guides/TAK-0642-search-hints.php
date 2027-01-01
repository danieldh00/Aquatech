<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0642',
    title: 'Zoektermen per kenmerk',
    what: 'Schrijf per kenmerk op hoe leveranciers het noemen en wat juist niet bedoeld is. Het uitlezen van een PDF of foto en het opzoeken gebruiken dat bij elk artikel.',
    screens: ['/beheer/specificaties'],
    steps: [
        'Ga naar Beheer > Specificaties en klik bij een kenmerk op "Wijzigen".',
        'Vul "Zoektermen en aanwijzingen" in, bijvoorbeeld bij de stroom: "In, rated current, Nennstrom. Niet: aanloopstroom, Imax."',
        'Klik op "Opslaan". Het geldt meteen voor alle artikelen en categorieën met dit kenmerk. Klanten zien de tekst niet.',
        'Lees daarna bij een artikel de PDF uit. Ook nu wordt er niets bewaard voordat je zelf op "Opslaan" klikt.',
    ],
    modules: ['voorraad'],
    rights: ['artikelen.volledig'],
);
