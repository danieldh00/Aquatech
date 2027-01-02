<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0644',
    title: 'PDF\'s van een artikel in de webshop',
    what: 'Een PDF bij een artikel staat vanzelf op de productpagina. Wat klanten niet mogen zien, zet je met een klik uit.',
    screens: ['/artikelen/artikel'],
    steps: [
        'Open een artikel en klap "Afbeelding en PDF\'s" open.',
        'Kies bij "PDF\'s toevoegen" een of meer bestanden. Zijn ze niet voor klanten, zet dan eerst "Nieuwe PDF\'s meteen tonen op de productpagina" uit.',
        'Bij elke PDF staat of klanten hem zien: "Zichtbaar" of "Verborgen". Met "Tonen op de productpagina" zet je hem aan of uit.',
        'Heeft het artikel een hoofdproduct, dan toont het ook de PDF\'s daarvan. Je voegt ze een keer toe, bij het hoofdproduct.',
        'Blijft een PDF verborgen, dan staat de reden eronder. Sla het bestand opnieuw op als gewone PDF en voeg het nog eens toe.',
    ],
    rights: ['artikelen.bewerken'],
);
