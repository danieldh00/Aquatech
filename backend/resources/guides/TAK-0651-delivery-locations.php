<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0651',
    title: 'Bezorglocaties voor inkooporders',
    what: 'Je kiest per inkooporder waar de leverancier aflevert. Het adres komt op de PDF en in de mail; de klant ziet de locatie nooit.',
    screens: ['/beheer/bezorglocaties', '/inkooporders'],
    steps: [
        'Open "Beheer > Inkoop: bezorglocaties" en voeg je locaties toe, met het aantal extra werkdagen tot de klant.',
        'Kies op een leverancier bij "Standaard bezorglocatie" waar hij meestal aflevert (te zien vanaf twee locaties).',
        'Kies op een inkooporder het "Afleveradres" en klik op "Afleveradres opslaan".',
        'Controleer de PDF. De verwachte dag die de klant ziet, schuift mee met de extra werkdagen.',
    ],
    rights: ['inkoop.bewerken', 'instellingen.volledig'],
);
