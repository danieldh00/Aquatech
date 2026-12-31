<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0621',
    title: 'Kiezen tussen Aquatechshop en Aquatechservice',
    what: 'Het menu laat met kleuren zien wat bij de webshop hoort, wat bij het installatiewerk en wat voor allebei is. Je kunt ook één onderdeel kiezen, dan zie je alleen wat je nodig hebt.',
    screens: ['/', '/bestellingen', '/werkorders', '/offertes', '/facturen'],
    steps: [
        'Kijk in het menu: het blauwe blok is Aquatechshop, het oranje blok is Aquatechservice. Daaronder staat wat voor allebei is.',
        'Kies bovenin Aquatechshop of Aquatechservice. Op een telefoon of smal scherm staat die keuze bovenaan in het menu.',
        'Het menu laat nu alleen dat onderdeel zien, met wat voor allebei is. De gekleurde lijn bovenin laat zien waar je in werkt.',
        'Open bijvoorbeeld Verkoop > Facturen. Het filter Soort staat al goed: Handel voor de shop, Installatie voor service. Je kunt het daar gewoon veranderen.',
        'Kies "Beide" om alles weer te zien. De Hub onthoudt je keuze op dit apparaat.',
    ],
    rights: [],
);
