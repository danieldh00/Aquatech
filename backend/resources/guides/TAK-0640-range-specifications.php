<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0640',
    title: 'Kenmerken met een bereik',
    what: 'Een laagste en een hoogste getal staan in één veld, zoals "Min - max debiet" 1800-5400. In de webshop vult de klant in wat nodig is, en vindt elk artikel waar dat getal binnen valt.',
    screens: ['/beheer/specificaties'],
    steps: [
        'Klik bij "Alle kenmerken" op "+ Kenmerk", kies het type "Bereik" en vul de naam en de eenheid in.',
        'Voeg het kenmerk toe aan een categorie. Met "Tonen als filter" komt het ook in de webshop als filter.',
        'Vul op het artikel in: 1800-5400, 1800 tot 5400 of één getal. Onder nul kan ook: -10 tot 40.',
        'Heb je al een apart minimum en maximum? Klik op "Samenvoegen tot bereik", kies beide en bekijk eerst het voorbeeld. Pas na "Samenvoegen" verandert er iets.',
    ],
    modules: ['voorraad'],
    rights: ['artikelen.volledig'],
);
