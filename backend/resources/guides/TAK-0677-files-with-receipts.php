<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0677',
    title: 'Facturen en vrachtpapieren bij een ontvangst',
    what: 'Je bewaart facturen, pakbonnen, foto\'s en vrachtpapieren bij de ontvangst waar ze bij horen. Inkoop en vracht staan apart.',
    screens: ['/artikelen/voorraad-boeken', '/voorraad/mutaties', '/voorraad/vracht'],
    steps: [
        'Nieuwe ontvangst: kies bij Voorraad boeken onder "Bestanden (optioneel)" je bestanden bij Inkoop of Vracht, of sleep ze erheen. Na het boeken staan ze bij de ontvangst.',
        'Later toevoegen: ga naar Voorraad > Mutaties en klik bij de ontvangst op "Toevoegen" in de kolom Bestanden. Kies de bestanden en klik op "Bewaren".',
        'Openen: klik in hetzelfde venster op de naam van het bestand.',
        'Vrachtfactuur: kies het bestand bij Voorraad > Vracht voor je boekt, of voeg het later toe in de lijst met geboekte vrachtfacturen.',
    ],
    modules: ['voorraad'],
    rights: ['voorraad.bewerken', 'gegevens.inkoopprijzen'],
);
