<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0472',
    title: 'Werkorder met samenvatting en volgende stap',
    what: 'Een werkorder opent met wat je nu moet doen, de klant en de planning. Alle andere onderdelen staan eronder als dichte regels met een korte samenvatting.',
    screens: ['/werkorders'],
    steps: [
        'Open een werkorder. Bovenaan staat "Volgende stap" met één knop. Die knop opent het onderdeel dat aan de beurt is.',
        'Klik bij "Planning" op "Bewerken", verander de datum en klik op "Opslaan". Met "Annuleren" krijg je de oude datum terug.',
        'Klik op de regel "Werkinstructies". Typ iets en klik de regel weer dicht: er staat nu "Niet opgeslagen" op de regel en onderaan blijft "Opslaan" in beeld.',
        'Open de regel weer. Je tekst staat er nog. Klik op "Opslaan".',
    ],
    modules: ['werkorders'],
    rights: ['werkorders.bewerken'],
);
