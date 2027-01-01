<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0635',
    title: 'De website aquatechservice.nl bijwerken',
    what: 'Je past teksten en foto\'s van de website aan in de Hub, en maakt pagina\'s met de paginabouwer.',
    screens: ['/website', '/websitecijfers'],
    steps: [
        'Open in het menu Aquatechservice > Website en kies Pagina\'s, Diensten, Projecten, Stappen of Reviews.',
        'Klik op een regel, pas de tekst of foto aan en klik op Opslaan. Bezoekers zien het meteen.',
        'Bij een pagina kun je ook op "Bewerken in paginabouwer" klikken. Sleep blokken naar de pagina en typ in de tekst zelf.',
        'De paginabouwer bewaart een concept. Bezoekers zien het pas na Publiceren, en je kunt altijd terug naar de gewone pagina.',
        'Onder Afbeeldingen zie je waar elke foto staat. Kies "Zware foto\'s" en klik op "Lichter maken" als een pagina traag is, of vul de alt-tekst in.',
        'Een pagina voor meer plaatsen maak je onder Concepten met "Plaatspagina\'s maken". Controleer de lijst, bekijk een voorbeeld en zet de concepten online.',
        'Onder SEO-tips zie je per pagina wat beter kan voor Google. In de pagina zelf schrijft AI op verzoek een voorstel; jij kiest of je het invult.',
        'Telefoonnummer, footer, statistieken en wie de aanvragen per mail krijgt, wijzig je onder Instellingen.',
        'Hoe de website het doet, zie je onder Websitecijfers: bezoek, Google en Clarity. Klik bij een zoekopdracht op Verbeteren om de pagina te openen die erbij past.',
        'Google en Clarity koppel je één keer onder Website > Instellingen.',
        'Iets verwijderd? Onder Archief zet je het terug.',
    ],
    rights: ['website.inzien'],
);
