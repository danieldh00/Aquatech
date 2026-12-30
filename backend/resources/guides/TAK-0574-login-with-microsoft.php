<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0574',
    title: 'Inloggen met Microsoft',
    what: 'Je logt in met je werkaccount van Microsoft en hoeft de tweede stap alleen nog daar te doen.',
    screens: ['/beheer/koppelingen/microsoft-inloggen', '/beveiliging'],
    steps: [
        'Open Beheer > Koppelingen > Microsoft (inloggen) en klik op "Automatisch inrichten met Microsoft".',
        'Open de link, vul de code in en log in als Globale beheerder. De app maakt zelf een registratie die alleen kan inloggen.',
        'Ga naar Mijn profiel en klik bij Microsoft-account op "Microsoft-account koppelen". Vul je wachtwoord en de code uit je app in.',
        'Kies je werkaccount bij Microsoft. Daarna staat in Mijn profiel aan welk account je gekoppeld bent.',
        'Log uit en klik op "Inloggen met Microsoft". Vroeg Microsoft om een tweede stap, dan ben je meteen binnen.',
        'Je wachtwoord met de code blijft werken, bijvoorbeeld als Microsoft niet bereikbaar is.',
    ],
    modules: [],
    rights: ['beheer'],
);
