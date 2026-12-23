<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0405',
    title: 'Documentopmaak per soort',
    what: 'Handel en Installatie kunnen elk een eigen logo, kleuren, voettekst en bedrijfsgegevens hebben. Offerte, factuur, orderbevestiging en mails kiezen vanzelf de juiste.',
    screens: ['/beheer/documentopmaak'],
    steps: [
        'Zet de schakelaar op Installatie, verander een kleur en de naam in het blok Bedrijf en sla op.',
        'Open de PDF van een offerte Installatie: de nieuwe opmaak staat erop.',
        'Open de PDF van een offerte Handel: die is niet veranderd.',
        'Maak een factuur van de offerte Installatie en controleer opmaak en IBAN.',
    ],
    modules: ['offertes', 'facturen'],
    rights: ['instellingen.bewerken', 'facturen.volledig'],
    settings: [
        'Zonder eigen opmaak ziet Installatie eruit als Handel.',
    ],
);
