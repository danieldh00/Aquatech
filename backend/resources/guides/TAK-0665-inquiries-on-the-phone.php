<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0665',
    title: 'Aanvragen beantwoorden op je telefoon',
    what: 'Je leest en beantwoordt aanvragen van beide sites in de mobiele app, en bekijkt er de cijfers van de website.',
    screens: ['/aanvragen/aquatechshop', '/aanvragen/aquatechservice', '/websitecijfers'],
    steps: [
        'Open de mobiele app en tik op Aanvragen, onderin of op Start. Daar staat ook hoeveel er op antwoord wachten.',
        'Kies zo nodig één site of een andere status, of zoek op nummer, naam of bericht.',
        'Tik op een aanvraag voor het hele gesprek. Een foto of bestand download je door erop te tikken.',
        'Tik op Antwoorden, typ je bericht en kies Versturen of "Versturen en afhandelen". De klant krijgt het als mail.',
        'Sluit je de app halverwege, dan staat je tekst er de volgende keer nog.',
        'Zet onder Meldingen in de app de meldingen aan om een nieuwe aanvraag meteen op je telefoon te zien.',
        'De bezoekcijfers, Google en Clarity vind je op Start onder Cijfers website.',
    ],
    rights: ['mobiel.klanten'],
    modules: ['pwa'],
);
