<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0463',
    title: 'SEO-suggesties bij een artikel',
    what: 'Bij elk artikel en elke artikelgroep staat wat er beter kan voor zoekmachines: titel, omschrijving, merk, productomschrijving en afbeelding. "Voorstel van AI" schrijft een voorstel; jij kiest per veld of je het overneemt.',
    screens: ['/artikelen'],
    steps: [
        'Open een artikel dat in de webshop staat. In de kaart "Webshop" staat rechtsboven hoeveel suggesties er zijn.',
        'Lees de suggesties. Pas een veld aan: de suggestie verdwijnt zodra het klopt.',
        'Bekijk het voorbeeld van het zoekresultaat in Google. Het verandert mee terwijl je typt.',
        'Klik op "Voorstel van AI" (werkt als er een AI-sleutel is ingesteld). Klik op "Overnemen" bij wat je wilt gebruiken; er wordt nog niets opgeslagen.',
        'Klik op "Webshop opslaan". Een overgenomen productomschrijving staat in het veld Omschrijving en sla je op met het artikel zelf.',
        'Open de artikelpagina in de webshop: titel, omschrijving en merk zijn aangepast.',
        'Open een artikelgroep: ook die heeft nu de kaart "Webshop", want de groep heeft een eigen pagina in de webshop.',
    ],
    modules: ['webshop'],
    rights: ['artikelen.bewerken'],
);
