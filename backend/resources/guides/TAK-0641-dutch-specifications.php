<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0641',
    title: 'Specificaties uit een PDF in het Nederlands',
    what: 'Waarden uit een PDF, foto of webpagina komen in het Nederlands in de velden, ook als de bron Engels is. Hetzelfde gegeven staat bij alle varianten gelijk geschreven, zoals "RVS 304".',
    screens: ['/artikelen'],
    steps: [
        'Open een hoofdproduct met varianten en klap het blok "Specificaties" open.',
        'Klik op "Informatie ophalen uit PDF of foto" of op "Kenmerken opzoeken". Alleen lege velden krijgen een voorstel.',
        'Kijk de velden met "Controleer" na. Daar staat ook wat er in de bron staat, bijvoorbeeld bij een vertaling.',
        'Klik op "Opslaan". Pas dan wordt er iets bewaard. Waarden die je eerder opsloeg, veranderen niet vanzelf.',
    ],
    modules: ['voorraad'],
    rights: ['artikelen.volledig'],
);
