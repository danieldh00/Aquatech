<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0647',
    title: 'Meerdere subartikelen tegelijk verplaatsen',
    what: 'Je vinkt subartikelen aan en zet ze in één keer onder een ander of een nieuw hoofdartikel. Code, voorraad, prijzen en historie blijven gelijk.',
    screens: ['/artikelen'],
    steps: [
        'Open een hoofdproduct en klap het blok "Subartikelen" open. Vink de rijen aan, of gebruik het vakje boven de lijst voor allemaal.',
        'Klik op "Verplaatsen" en kies "Bestaand hoofdartikel" (zoeken) of "Nieuw hoofdartikel" (naam en code).',
        'Pas zo nodig de optiewaarde per artikel aan en klik op "Verplaatsen". Komt een waarde twee keer voor, dan wordt er niets verplaatst.',
        'Losse artikelen toevoegen gaat met "+ Bestaand artikel toevoegen": zoek, vink meerdere resultaten aan en klik op "toevoegen".',
    ],
    modules: ['voorraad'],
    rights: ['artikelen.bewerken'],
);
