<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0673',
    title: 'Leverancier instellen bij veel artikelen tegelijk',
    what: 'In "Bulk bewerken" kies je één leverancier voor alle gekozen artikelen en de subartikelen van gekozen hoofdartikelen.',
    screens: ['/artikelen/overzicht'],
    steps: [
        'Vink artikelen of hoofdartikelen aan en klik op "Bulk bewerken".',
        'Kies onder "Gegevens" een leverancier.',
        'Kies wat er gebeurt als een artikel al een andere leverancier heeft. "Toevoegen" laat alles staan wat er is. "Vervangen" haalt de oude voorkeursleverancier weg bij het artikel.',
        'Klik op "Controleren". Je ziet per artikel de leverancier nu en straks. Pas met "Doorvoeren" wordt het opgeslagen.',
    ],
    modules: ['voorraad'],
    rights: ['artikelen.volledig', 'gegevens.inkoopprijzen'],
);
