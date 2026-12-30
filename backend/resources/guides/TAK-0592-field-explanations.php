<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0592',
    title: 'Uitleg achter een vraagteken',
    what: 'De uitleg bij een veld of vinkje staat achter een klein vraagteken naast de naam. Zo blijft het scherm kort en is de uitleg er als je hem nodig hebt.',
    screens: ['/artikelen/overzicht'],
    steps: [
        'Open een artikel en kijk in het blok "Basis". Onder de velden en vinkjes staat geen vaste uitleg meer.',
        'Wijs met de muis het vraagteken achter "Uitlopend" aan. De uitleg verschijnt en verdwijnt weer als je weggaat.',
        'Klik op het vraagteken. De uitleg blijft staan en het vinkje verandert niet. Klik ergens anders om hem te sluiten.',
        'Op een telefoon of tablet: tik op het vraagteken en tik ergens anders om de uitleg te sluiten.',
        'Met het toetsenbord: ga met Tab naar het vraagteken, druk op Enter en sluit met Escape.',
    ],
    rights: ['artikelen.volledig'],
);
