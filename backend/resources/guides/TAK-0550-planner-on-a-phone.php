<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0550',
    title: 'Planner op de telefoon voor bezoekers',
    what: 'Een bezoeker zonder account maakt op zijn telefoon in drie stappen een plan met prijs: tuin, water, plan. Zelf tekenen kan nog steeds, achter "Zelf aanpassen".',
    screens: ['/plannen'],
    steps: [
        'Open op een telefoon de webshop en kies de beregeningsplanner.',
        'Kies "Maten invullen", vul de breedte en lengte in en tik op "Verder".',
        'Meet hoe lang een emmer van 10 liter vult, of kies "Weet ik niet", en tik op "Bekijk mijn plan".',
        'Bestel het materiaal, vraag een offerte aan of tik op "Zelf aanpassen".',
        'De knop voor een offerte staat er alleen als "Tekening indienen zonder account" aan staat.',
    ],
    modules: ['beregening', 'webshop'],
    rights: ['plannen.inzien'],
);
