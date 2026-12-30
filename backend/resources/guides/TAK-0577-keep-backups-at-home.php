<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0577',
    title: 'Kopie van de back-ups op de Proxmox',
    what: 'De Proxmox haalt elk uur de nieuwe back-ups van de server op en bewaart ze. Hier zie je of dat lukt.',
    screens: ['/beheer/systeem/back-ups', '/beheer/systeem/bewaking'],
    steps: [
        'Open Beheer > Systeem > Back-ups. Op de VPS staat bij Overzicht de kaart "Kopie op de Proxmox"; op de testomgeving pas als er een kopie is gemeld.',
        'De kaart toont wanneer de laatste kopie lukte, hoeveel back-ups er zijn en hoeveel ruimte er over is.',
        'Mislukt een ronde, dan staat de reden erbij. De volgende ronde is een uur later.',
        'Lukt het een dag lang niet, dan geeft Beheer > Systeem > Bewaking een waarschuwing.',
    ],
    modules: [],
    rights: ['systeem.inzien'],
);
