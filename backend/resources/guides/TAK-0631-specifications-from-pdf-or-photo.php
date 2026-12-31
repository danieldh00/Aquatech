<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0631',
    title: 'Specificaties ophalen uit PDF, foto of internet',
    what: 'De lege velden van het blok "Specificaties" worden ingevuld met wat er in de PDF\'s en op de foto van het artikel staat, of op internet.',
    screens: ['/artikelen/artikel'],
    steps: [
        'Open een artikel en zet de PDF of foto bij "Afbeelding en PDF\'s".',
        'Klik in het blok "Specificaties" op "Informatie ophalen uit PDF of foto". Dit kan een minuut duren.',
        'Is er nog iets leeg? Klik op "Kenmerken opzoeken". Dan wordt op internet gezocht naar alleen de lege velden.',
        'Bekijk de ingevulde velden. Onder elk veld staat uit welke PDF, foto of webpagina de waarde komt. Bij "Controleer" staat waarom je even moet kijken.',
        'Pas aan wat niet klopt en klik op "Opslaan". Wat al was ingevuld, blijft staan.',
    ],
    rights: ['artikelen.bewerken'],
);
