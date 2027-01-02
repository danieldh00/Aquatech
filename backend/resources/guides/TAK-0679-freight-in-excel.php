<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0679',
    title: 'Transportkosten in het Excel-bestand',
    what: 'De transportkosten per eenheid uit het Excel-bestand van Voorraad boeken tellen nu mee in de kostprijs, ook bij voorraad die al geboekt is.',
    screens: ['/artikelen/voorraad-boeken'],
    steps: [
        'Nieuwe ontvangst: vul in het bestand naast Aantal ook "Transportkosten per eenheid" in en boek het bestand als ontvangst.',
        'Al geboekt: kies bij Soort "Transportkosten aanvullen" en klik op "Excel inlezen". Neem hetzelfde bestand als bij de ontvangst.',
        'Klik op "Controleren". Je ziet per artikel de nieuwe transportkosten en bovenaan het totaal. Dat totaal hoort gelijk te zijn aan je vrachtfactuur.',
        'Klik op "Boeken". De aantallen blijven gelijk. Nog een keer inlezen telt niets dubbel.',
    ],
    modules: ['voorraad'],
    rights: ['voorraad.correctie', 'gegevens.inkoopprijzen'],
);
