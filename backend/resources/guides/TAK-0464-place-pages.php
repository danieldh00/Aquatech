<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0464',
    title: 'Plaatspagina\'s maken met een sjabloon',
    what: 'Eén sjabloon en een lijst met plaatsen geven voor elke plaats een eigen pagina in de webshop, op /beregening/<plaats>/. Verandert het sjabloon, dan veranderen alle plaatsen mee.',
    screens: ['/beheer/webshop/inhoud'],
    steps: [
        'Ga naar Beheer > Webshop-inhoud en open het tabblad "Plaatsen".',
        'Klik op "Sjabloon bewerken". Typ {plaats} waar de naam van de plaats moet komen. Het blok "Eigen tekst van de plaats" is de plek voor de tekst die per plaats verschilt. Klik op "Publiceren".',
        'Klik op "+ Plaatsen toevoegen" en zet elke plaats op een eigen regel. Plaatsen die al bestaan, worden overgeslagen.',
        'Klik bij een plaats op "Bewerken" en voeg een blok Tekst toe met minstens 80 woorden over die plaats: grondsoort, waterdruk, een klus die jullie er deden.',
        'Klik op "Alle concepten publiceren". In de kolom "Google" zie je welke plaatsen Google mag tonen en wat er bij de andere nog mist.',
        'Open /beregening/ in de webshop. Daar staan alle plaatsen; de link staat ook onderaan de webshop.',
    ],
    modules: ['webshop'],
    rights: ['webshop.bewerken', 'webshop.publiceren'],
);
