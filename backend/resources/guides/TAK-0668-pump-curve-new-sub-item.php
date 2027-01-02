<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0668',
    title: 'Pompcurve vanzelf bij een nieuw subartikel',
    what: 'Maak je een subartikel bij een pomp, dan vult AquaTech de pompcurve zelf in uit de PDF van het hoofdproduct. Je hoeft niet meer op "Uit PDF lezen" te klikken.',
    screens: ['/artikelen'],
    steps: [
        'Zet de PDF van de fabrikant bij het hoofdproduct. "Pompcurve" moet aanstaan bij de categorie (Beheer > Artikelen: specificaties).',
        'Voeg bij "Subartikelen" een nieuw subartikel toe en sla het op.',
        'Klap het blok "Pompcurve" open. De punten staan er meteen, of na ongeveer een minuut als de PDF nog gelezen moet worden.',
        'Staat er "Controleer", lees dan de reden. Kloppen de punten, klik dan op "Klopt". Pas daarna staat de grafiek in de webshop.',
        'Blijft een pomp leeg omdat de rij niet duidelijk is, vul de punten dan zelf in en klik op "Opslaan". Of klik op "Leeg laten".',
    ],
    modules: ['webshop', 'voorraad'],
    rights: ['artikelen.volledig'],
);
