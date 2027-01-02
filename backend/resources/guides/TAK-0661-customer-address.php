<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0661',
    title: 'Adres van de klant op de inkooporder',
    what: 'Kies je "Adres van de klant", dan staat het adres van de klantorder er meteen. Een order met een onvolledig adres gaat niet naar de leverancier.',
    screens: ['/inkooporders'],
    steps: [
        'Open een inkooporder in concept die bij een klantorder hoort.',
        'Kies bij "Afleveradres" eerst een eigen locatie en klik op "Afleveradres opslaan". Kies daarna "Adres van de klant": naam, straat, postcode en plaats worden ingevuld en meteen opgeslagen.',
        'Maak de postcode leeg en klik op "Goedkeuren en versturen": je krijgt bij het veld te zien wat ontbreekt.',
        'Verander het adres op de klantorder. Het concept neemt het nieuwe adres over, tenzij je zelf een ander adres had ingevuld.',
    ],
    modules: ['webshop'],
    rights: ['inkoop.bewerken'],
);
