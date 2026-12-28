<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0539',
    title: 'Klaar voor livegang en herstel',
    what: 'Bij de back-ups zie je of de sleutels voor herstel kloppen en wat er na een terugzetting ontbreekt. Bewaking let op de grootte van de database en op verouderde serverbestanden, en Updates laat zien hoe lang de app weg was.',
    screens: ['/beheer/systeem/back-ups', '/beheer/systeem/bewaking', '/beheer/systeem/updates'],
    steps: [
        'Open Back-ups en kijk op Overzicht bij "Sleutels voor herstel". Vergelijk beide vingerafdrukken met die in de wachtwoordkluis.',
        'Is er de laatste zeven dagen een back-up teruggezet, open dan het tabblad Terugzetten. Bovenaan staat wat er sinds die back-up is bijgekomen en opnieuw moet.',
        'Open Bewaking en zoek "Grootte van de database" en "Serverbestanden horen bij deze versie".',
        'Open Updates. Na de eerstvolgende update staat er "Niet bereikbaar bij de laatste update" met het aantal seconden.',
    ],
    rights: ['beheer'],
    settings: ['De server moet de nieuwe servertaken hebben gedraaid, anders blijft een deel van deze gegevens leeg.'],
);
