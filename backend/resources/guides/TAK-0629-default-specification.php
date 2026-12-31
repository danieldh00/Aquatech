<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0629',
    title: 'Standaardwaarde per categorie',
    what: 'Een waarde die voor alle artikelen in een categorie gelijk is, vul je één keer in. Een eigen waarde op het artikel of de variant gaat voor.',
    screens: ['/beheer/specificaties'],
    steps: [
        'Kies een categorie, vul bij een kenmerk "Standaardwaarde" in en klik op "Opslaan".',
        'Open een artikel uit die categorie. In het blok "Specificaties" staat de waarde grijs en cursief.',
        'Vul op het artikel een eigen waarde in en sla op: die gaat voor. Maak hem leeg en de standaardwaarde komt terug.',
        'Bekijk het artikel in de webshop: de waarde staat in de tabel "Specificaties".',
    ],
    modules: ['webshop'],
    rights: ['artikelen.volledig'],
);
