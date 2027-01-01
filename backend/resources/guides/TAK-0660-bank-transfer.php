<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0660',
    title: 'Vooraf betalen per bank in de webshop',
    what: 'Een klant kan in de webshop kiezen voor vooraf overmaken per bank, ook zonder account. De bestelling wacht tot je op "Betaling ontvangen" klikt.',
    modules: ['webshop'],
    rights: ['verkooporders.bewerken'],
    screens: ['/bestellingen'],
    steps: [
        'Leg in de webshop een artikel in de winkelwagen, ga naar Afrekenen en bestel als gast met "Vooraf overmaken per bank".',
        'Op de bestelpagina en in de mail staan het bedrag, de IBAN, de naam en het bestelnummer.',
        'Open de bestelling bij Verkooporders. Er staat "Vooraf betalen: Open" en de bestelling staat niet bij Orderpick.',
        'Klik op "Betaling ontvangen" en bevestig. De factuur wordt betaald gemaakt en de bestelling staat bij Orderpick.',
    ],
);
