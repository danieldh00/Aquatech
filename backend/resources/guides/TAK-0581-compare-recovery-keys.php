<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0581',
    title: 'Sleutels voor herstel vergelijken',
    what: 'Je ziet of de Proxmox dezelfde sleutels heeft als deze server. Zonder de juiste sleutels is een back-up niet te openen.',
    screens: ['/beheer/systeem/back-ups', '/beheer/systeem/bewaking'],
    steps: [
        'Open Beheer > Systeem > Back-ups en zoek bij Overzicht de kaart "Sleutels voor herstel".',
        'Achter elke sleutel staat "Gelijk aan de Proxmox", "Verschilt van de Proxmox" of "Nog niet gemeld door de Proxmox".',
        'Verschilt er een, dan geeft Beheer > Systeem > Bewaking een waarschuwing met wat je moet doen.',
    ],
    modules: [],
    rights: ['systeem.inzien'],
);
