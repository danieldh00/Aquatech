<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0407',
    title: 'Excel inlezen bij Voorraad boeken',
    what: 'De knoppen "Excel inlezen" en "Excel downloaden" staan bovenaan de pagina Voorraad boeken.',
    screens: ['/artikelen/voorraad-boeken'],
    steps: [
        'Kies een categorie of leverancier en klik op "Excel downloaden".',
        'Vul in het bestand aantallen in en sla op.',
        'Klik op "Excel inlezen", kies het bestand en klik op "Controleren".',
        'Klik op "Boeken". Wijzig je iets na het controleren, dan vraagt de app eerst een nieuwe controle.',
    ],
    modules: ['voorraad'],
    rights: ['voorraad.bewerken', 'voorraad.correctie'],
);
