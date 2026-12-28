<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0542',
    title: 'Werkbon invullen zonder verbinding',
    what: 'Uren en materiaal boek je ook zonder bereik, en wat je typt is terug nadat de app dicht was.',
    screens: ['/werkorders'],
    steps: [
        'Open in de mobiele app je werkbon en boek uren of materiaal. Zonder bereik blijft de boeking op je telefoon staan.',
        'Bovenaan zie je "Wacht op verbinding". Zodra er bereik is, wordt alles vanzelf één keer geboekt.',
        'Tik bij Uren op "Volgens planning" om de geplande tijden in te vullen.',
        'Verkeerd geboekt? Tik bij je eigen regel op "Weghalen".',
        'App dichtgegaan tijdens het typen? Open hetzelfde scherm. Je tekst staat er weer, met de knop "Wissen" om opnieuw te beginnen.',
        'Een getekende handtekening wordt niet bewaard. Laat die pas zetten als je afmeldt.',
    ],
    modules: ['pwa', 'werkorders'],
    rights: ['werkorders.inzien'],
);
