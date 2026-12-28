<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0544',
    title: 'Verkooporders bijwerken',
    what: 'Je corrigeert een bestelling, ziet vooraf wat een wijziging kost en houdt de klant op de hoogte.',
    screens: ['/bestellingen'],
    steps: [
        'Filter de lijst op periode of kies "Wacht op betaling". De Excel-export volgt je filters.',
        'Open een bestelling en klik "Gegevens wijzigen" om het adres, e-mailadres of telefoonnummer te corrigeren. Je ziet daarna of er nog een label of pakbon met het oude adres is.',
        'Pas bij "Bestelling wijzigen" een aantal aan. Het nieuwe totaal staat er al voordat je opslaat.',
        'Klik "Bevestiging opnieuw versturen" als de klant de mail kwijt is.',
        'Klik "Opnieuw bestellen" om dezelfde artikelen nog eens te bestellen, met de prijzen van vandaag.',
        'Bij "Annuleren" krijgt de klant een mail met jouw reden. Haal het vinkje weg als je dat niet wilt.',
    ],
    modules: ['webshop'],
    rights: ['verkooporders.bewerken'],
);
