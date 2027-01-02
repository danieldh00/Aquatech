<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0674',
    title: 'Artikelen bijwerken met één Excel-bestand',
    what: 'In het Excel-bestand van de artikelen vul je nu ook merk, fabrikantcode, aantal per bestelling en voorraadgrenzen in. Leveranciers staan op een eigen tabblad.',
    screens: ['/artikelen/import-export'],
    steps: [
        'Kies bij "Artikelen exporteren" een merk, categorie of zoekterm, of laat alles leeg voor alle artikelen. Klik op "Exporteer".',
        'Vul het tabblad "Artikelen" aan. Een lege cel verandert niets. Merken en leveranciers kies je uit de lijst in de cel.',
        'Op het tabblad "Leveranciers" staat één regel per artikel en leverancier. Voor een extra leverancier zet je er een regel bij met dezelfde code. Zet "Voorkeur" op ja bij één leverancier per artikel.',
        'Kies het bestand bij "Artikelen importeren" en klik op "Controleren". Je ziet per artikel wat er verandert en welke regels fout zijn.',
        'Klik op "artikelen opslaan". Bij een groot bestand zie je hoeveel artikelen er nog komen; laat de pagina dan open.',
    ],
    modules: ['voorraad'],
    rights: ['artikelen.importexport'],
);
