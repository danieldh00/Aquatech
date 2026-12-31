<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0620',
    title: 'Aanvragen van klanten afhandelen',
    what: 'Vragen via het contactformulier van de webshop staan nu in de Hub. Je ziet wat nieuw is, wie het oppakt en bij welke klant het hoort.',
    screens: ['/aanvragen/aquatechshop', '/aanvragen/aquatechservice'],
    steps: [
        'Open in het menu Aanvragen > Aquatechshop. Bovenaan staan de nieuwe aanvragen; het getal in het menu telt wat op ons wacht.',
        'Klik op een aanvraag. Je ziet het bericht, de contactgegevens en de klant als het e-mailadres bekend is.',
        'Kies bij Status "In behandeling". Je wordt dan vanzelf de behandelaar; je kunt ook een collega kiezen.',
        'Beantwoord de vraag via het e-mailadres of telefoonnummer onder Contact.',
        'Schrijf in "Interne notitie" wat er is afgesproken en klik op Opslaan. De klant ziet dit niet.',
        'Is het klaar? Kies "Afgehandeld". De aanvraag verdwijnt uit de lijst en is terug te vinden met het filter Status.',
    ],
    rights: ['klanten.inzien'],
);
