<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0576',
    title: 'Tweede stap overlaten aan Microsoft',
    what: 'Eén keer inloggen bij Microsoft is genoeg: de app vraagt daarna geen eigen code meer.',
    screens: ['/beheer/koppelingen/microsoft-inloggen'],
    steps: [
        'Controleer eerst of Microsoft voor al je accounts een tweede stap (MFA) verplicht.',
        'Open Beheer > Koppelingen > Microsoft (inloggen), vink "Tweede stap overlaten aan Microsoft" aan en klik op Opslaan.',
        'Log uit en klik op "Inloggen met Microsoft". Je bent binnen zonder code van de app.',
        'Log uit en log in met je wachtwoord. De app vraagt dan nog wel om de code.',
    ],
    modules: [],
    rights: ['beheer'],
);
