<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0637',
    title: 'Pompcurve bij een pomp',
    what: 'De webshop toont bij een pomp een grafiek: hoeveel water geeft de pomp bij welke hoogte. Jij zet het aan per categorie en vult de punten in, of laat ze uit de PDF van de fabrikant lezen.',
    screens: ['/beheer/specificaties', '/artikelen'],
    steps: [
        'Ga naar Beheer > Artikelen: specificaties, kies de categorie met pompen, vink "Pompcurve" aan en klik op "Opslaan".',
        'Open een pomp uit die categorie en klap het blok "Pompcurve" open. Staat de PDF van de fabrikant bij het artikel, klik dan op "Uit PDF lezen". Alle varianten zonder punten krijgen een voorstel.',
        'Controleer de punten, vooral waar "Controleer" staat. Vul aan met "+ Punt toevoegen" en klik op "Opslaan". Pas dan wordt er iets bewaard.',
        'Open de pomp in de webshop. Onder de omschrijving staat de grafiek, met de gekozen pomp in blauw en de andere pompen met hetzelfde debiet in grijs.',
    ],
    modules: ['webshop', 'voorraad'],
    rights: ['artikelen.volledig'],
);
