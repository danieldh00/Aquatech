<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0639',
    title: 'Ontbrekende varianten uit een PDF',
    what: 'Na het uitlezen van de PDF van een hoofdproduct zie je welke varianten uit de serie nog niet in het systeem staan. Je voegt ze toe of zegt dat je ze niet voert.',
    screens: ['/artikelen'],
    steps: [
        'Open een hoofdproduct met een PDF van de serie en klik bij "Specificaties" op "Informatie ophalen uit PDF of foto".',
        'De ontbrekende varianten staan onderaan de lijst "Subartikelen", met "Ontbreekt" ervoor. Klik op "Toevoegen". De naam en de optiewaarde volgen je bestaande subartikelen. Is iets niet duidelijk uit de PDF, dan opent een venster: vul in wat tussen [ ] staat en klik op "Opslaan".',
        'De kenmerken uit de PDF komen als voorstel bij "Specificaties"; controleer ze en klik op "Opslaan".',
        'Open de nieuwe variant, vul de artikelcode en de prijs in en zet hem aan bij de webshop. Tot die tijd staat hij niet in de webshop.',
        'Verkoop je een variant niet? Klik op "Niet voeren", dan wordt hij bij dit product niet meer gemeld. Met "Toch voeren" draai je dat terug.',
        'De lijst blijft staan als je het artikel later weer opent. Lees je de PDF opnieuw, dan wordt de lijst bijgewerkt.',
    ],
    modules: ['voorraad'],
    rights: ['artikelen.bewerken'],
);
