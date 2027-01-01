<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0650',
    title: 'Leverancier vult track & trace in',
    what: 'In de mail met een inkooporder voor een klant staat een eigen link. Daarmee vult de leverancier zelf track & trace in, zonder account.',
    screens: ['/inkooporders'],
    steps: [
        'Verstuur een inkooporder bij een klantorder. De link staat vanzelf in de mail.',
        'Open de link zoals de leverancier dat doet, plak een of meer links en klik op "Send tracking".',
        'Je krijgt een mail en ziet de pakketten op de inkooporder, met "ingevuld door de leverancier".',
        'Op de inkooporder kun je de link kopiëren, vernieuwen of intrekken. Hij werkt 90 dagen en stopt als de order is ontvangen.',
    ],
    rights: ['inkoop.bewerken'],
);
