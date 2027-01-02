<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0641',
    title: 'Specificaties uit een PDF in het Nederlands',
    what: 'Waarden uit een PDF, foto of webpagina komen in het Nederlands in de velden, ook als de bron Engels is. Hetzelfde gegeven staat bij alle varianten gelijk geschreven, zoals "RVS 304".',
    screens: ['/artikelen'],
    steps: [
        'Open een hoofdproduct met varianten en klap het blok "Specificaties" open.',
        'Klik op "Informatie ophalen uit PDF of foto" of op "Kenmerken opzoeken". Lege velden krijgen een voorstel. Een tekst die al in een veld stond in een andere taal, komt er in het Nederlands te staan, met "Was:" eronder.',
        'Kijk de velden met "Controleer" na. Klik erop om te zien waarom, en wat er in de bron staat, bijvoorbeeld bij een vertaling.',
        'Staat er "Kies" bij een veld? Dan heeft de PDF meer rijen voor die variant, zoals per motortype. Klik op de rij die klopt, of boven de tabel op de knop voor alle varianten. Vul je vooraf de koeling van de motor in, dan kiest het uitlezen zelf.',
        'Klik op "Opslaan". Pas dan wordt er iets bewaard. Waarden die je eerder opsloeg, veranderen dus ook pas dan.',
    ],
    modules: ['voorraad'],
    rights: ['artikelen.volledig'],
);
