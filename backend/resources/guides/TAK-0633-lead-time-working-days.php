<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0633',
    title: 'Uitleg bij de levertijd in de webshop',
    what: 'Klanten zien achter elke levertijd een "?" met jouw uitleg. Alle levertijden zijn in werkdagen.',
    screens: ['/beheer/webshop/verzenden'],
    steps: [
        'Pas bij "Uitleg bij de levertijd" de tekst aan en klik op "Opslaan". Leeg geeft de standaardtekst terug.',
        'Controleer bij elke bezorgmethode "Levertijd van" en "Levertijd tot": die getallen tellen nu als werkdagen.',
        'De levertijd van een artikel vul je in bij het artikel zelf: zet "Voorraadweergave in de webshop" op "In nalevering" en vul een getal of een bereik zoals 5-10 in.',
    ],
    rights: ['instellingen.bewerken'],
);
