<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0545',
    title: 'Lijsten blijven staan zoals je ze achterliet',
    what: 'Je zoekopdracht, filters, sortering en pagina staan in het adres van de lijst. Ook vind je bestellingen en inkoop in het zoekveld links.',
    screens: ['/bestellingen', '/klanten', '/inkooporders', '/leveranciers'],
    steps: [
        'Open Bestellingen, zoek op een naam en kies een status. Je ziet je keuze in het adres.',
        'Open een bestelling en ga terug met de knop van je browser, of bovenin op "Webshopbestellingen". Je ziet dezelfde lijst.',
        'Kopieer het adres en stuur het naar een collega. Die ziet dezelfde lijst, als hij het recht heeft.',
        'Typ in het zoekveld links het nummer van een bestelling, een inkooporder of een container.',
        'Open een klant. Het blok "Bestellingen" toont de laatste tien.',
    ],
    modules: ['webshop', 'voorraad'],
    rights: ['klanten.inzien', 'verkooporders.inzien', 'inkoop.inzien'],
);
