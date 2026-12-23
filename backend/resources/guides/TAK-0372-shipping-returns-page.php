<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0372',
    title: 'Pagina Verzending & retouren en akkoord bij afrekenen',
    what: 'Eén pagina met verzending, retour en herroepingsrecht, met links onderaan de webshop. Bij het afrekenen legt de app het akkoord op de voorwaarden vast.',
    screens: ['/beheer/webshop/inhoud'],
    steps: [
        'Vul de tekst van de pagina bij Beheer > Webshop > Webshop-inhoud.',
        'Open de webshop en klik onderaan op "Verzending" en op "Retourbeleid".',
        'Ga afrekenen zonder het vinkje bij de voorwaarden: de bestelling gaat niet door.',
        'Zet het vinkje en bestel: het akkoord staat bij de bestelling in de app.',
    ],
    modules: ['webshop', 'webshop-bestellen'],
    rights: ['webshop.bewerken', 'verkooporders.inzien'],
    settings: [
        'Tekst van de pagina Verzending & retouren; een lege pagina staat niet in de webshop.',
        'Een klant die op rekening mag, of online betalen.',
    ],
);
