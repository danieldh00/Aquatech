<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0543',
    title: 'Voorraad terugzoeken en per locatie tellen',
    what: 'Je ziet de voorraad op een datum, voor wie iets gereserveerd is en welke orders verder kunnen na een ontvangst.',
    screens: ['/voorraad'],
    steps: [
        'Kies in Voorraad bij "Stand op" een datum, bijvoorbeeld 31 december. De Excel-export neemt die datum over.',
        'Zoek in Gereserveerd op een artikel. Je ziet voor welke order of werkorder en welke klant het vaststaat. Klik op het nummer om die te openen.',
        'Kies in Mutaties een artikel om alleen de bewegingen van dat artikel te zien. De bron is een link naar de order of telling.',
        'Boek een ontvangst. Daarna zie je welke orders op deze goederen wachtten, de oudste eerst.',
        'Kies bij een nieuwe telling de locaties die je wilt tellen. "Zonder locatie" is ook een keuze.',
    ],
    modules: ['voorraad'],
    rights: ['voorraad.inzien'],
);
