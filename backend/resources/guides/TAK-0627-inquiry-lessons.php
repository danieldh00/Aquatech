<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0627',
    title: 'Leren van eerdere aanvragen',
    what: 'Bij een aanvraag zie je wat er eerder speelde en wat jullie ervan leerden. Zo hoef je het antwoord niet opnieuw te bedenken.',
    screens: ['/aanvragen/geleerd', '/aanvragen/aquatechservice', '/aanvragen/aquatechshop'],
    steps: [
        'Open een aanvraag. Rechts bij "Eerder gehad" staan eerdere aanvragen van dezelfde klant, over hetzelfde artikel of met dezelfde vraag.',
        'Past een les erbij, klik dan op "Gebruik in antwoord". De zin staat dan in je antwoord en je kunt hem nog aanpassen.',
        'Zet je een aanvraag op Afgehandeld, vul dan bij "Wat leren we hiervan?" in waar het over ging en wat jullie leerden. Eén zin is genoeg en Overslaan mag.',
        'Zet geen naam, adres of telefoonnummer in een les: die blijft bewaard, ook als de aanvraag na 12 maanden verdwijnt.',
        'Bij Aanvragen > Geleerd staan alle lessen. Daar kun je ze wijzigen. Verwijderen kan met het recht Volledig op Klanten.',
    ],
    rights: ['klanten.inzien'],
);
