<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0417',
    title: 'Reistijd en tijd in de werkplaats',
    what: 'Een installatie-offerte en een werkorder laten zien hoeveel uur in de werkplaats, op locatie en onderweg nodig is. De prijs en wat de klant ziet veranderen niet. Hoort ook bij TAK-0411.',
    screens: ['/offertes', '/werkorders'],
    steps: [
        'Open een installatie-offerte met uren en een reistijd. Bij Uren en arbeid staan Reistijd en Totaal voor de planning.',
        'Vul bij Tijd in werkplaats bijvoorbeeld 3 in. Op locatie toont de rest van de verwachte uren; het bedrag blijft gelijk.',
        'Zet het vinkje Prefab bij een artikel dat in de werkplaats wordt voorbereid.',
        'Zet de offerte op Akkoord: de werkorder komt er vanzelf, anders maak je hem bij Werkorders. In het blok Tijd en werkplaats staan dezelfde tijd en de lijst Voorbereiden in werkplaats.',
        'Verander daar de tijd of een vinkje en sla op. De offerte verandert niet mee.',
        'Vul meer uren in dan verwacht: je krijgt een waarschuwing, opslaan kan gewoon.',
    ],
    modules: ['offertes', 'werkorders', 'planning'],
    rights: ['offertes.bewerken', 'werkorders.bewerken', 'beheer'],
    settings: [
        'Reistijd typ je zelf bij Reiskosten, ook bij Niet rekenen. Automatisch ophalen kan alleen met een sleutel bij Beheer > Koppelingen > Reistijd en afstand.',
    ],
);
