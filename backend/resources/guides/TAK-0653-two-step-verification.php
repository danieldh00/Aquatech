<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0653',
    title: 'Tweestapsverificatie voor kantoor',
    what: 'Wie met klanten, offertes, verkooporders of facturen werkt, logt in met een wachtwoord en een code uit een app. Monteurs en pickers loggen in met alleen hun wachtwoord.',
    screens: ['/beveiliging'],
    steps: [
        'Log in als iemand van kantoor die nog geen tweestapsverificatie heeft. Je komt vanzelf op Mijn profiel.',
        'Klik op "Tweestapsverificatie instellen", vul je wachtwoord in en scan de code met een app zoals Microsoft Authenticator.',
        'Vul de code uit de app in en bewaar de herstelcodes. Daarna werkt alles weer. Op andere apparaten log je opnieuw in.',
        'Log in als monteur of picker: die gaat meteen naar het eigen scherm.',
        'Geef een monteur bij Gebruikers een extra recht op offertes. Die moet het dan ook instellen.',
    ],
);
