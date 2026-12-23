<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0400',
    title: 'Algemene voorwaarden bij de offerte',
    what: 'Per soort offerte een PDF met algemene voorwaarden. Die gaat mee met de offertemail en staat bij het akkoord. De app bewaart met welke versie de klant akkoord ging.',
    screens: ['/offertes'],
    steps: [
        'Zet bij Offertes > Instellingen een PDF bij Handel en een andere bij Installatie.',
        'Verstuur een testofferte naar je eigen adres: de juiste PDF zit bij de mail.',
        'Open de link uit de mail: de voorwaarden zijn te openen naast het vinkje bij het akkoord.',
        'Geef akkoord en kijk op de offerte: je ziet welke versie is geaccepteerd.',
        'Vervang daarna de PDF: het oude akkoord houdt zijn eigen versie.',
    ],
    modules: ['offertes'],
    rights: ['offertes.versturen', 'instellingen.bewerken'],
    settings: [
        'Een PDF per soort van hoogstens 2 MB. Zonder PDF waarschuwt het verzendvenster.',
        'Gebruik een testklant met je eigen e-mailadres.',
    ],
);
