<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0596',
    title: 'Google Ads en Tag Manager in de webshop',
    what: 'Meet welke bestellingen uit advertenties komen. De webshop laadt Google pas nadat een bezoeker Marketing toestaat.',
    screens: ['/beheer/koppelingen/google'],
    steps: [
        'Zet bij Beheer > Modules "Google Ads" of "Google Tag Manager" aan. Je hebt er maar één nodig.',
        'Vul hier het Google Ads-ID (AW-) en het conversielabel in, of het Tag Manager-ID (GTM-), en sla op.',
        'Open de webshop in een privévenster, zonder in te loggen als medewerker. Onderaan staat de cookiemelding.',
        'Klik op "Instellingen". Marketing staat uit tot je het zelf aanzet.',
        'Sta Marketing toe en plaats een proefbestelling. De aankoop telt één keer, ook als je de bedankpagina opnieuw laadt.',
        'Klik onderaan de webshop op "Cookie-instellingen" om de keuze weer in te trekken.',
    ],
    modules: ['webshop'],
    rights: ['instellingen.bewerken'],
);
