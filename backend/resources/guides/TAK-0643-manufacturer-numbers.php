<?php

use App\Domains\Guides\Guide;

return new Guide(
    melding: 'TAK-0643',
    title: 'Fabrikantcodes plakken bij Subartikelen',
    what: 'In de lijst Subartikelen staat een eigen kolom "Fabrikantcode". Je plakt er in één keer een kolom uit Excel in. Een nummer dat al bestaat, wordt nooit een tweede artikel.',
    screens: ['/artikelen'],
    steps: [
        'Open een hoofdproduct en klap het blok "Subartikelen" open. Zet de rijen zo nodig eerst in dezelfde volgorde als je Excel-lijst.',
        'Klik in het eerste vak "Fabrikantcode" en plak (Ctrl+V) de kolom uit Excel. De lijst vult zich van boven naar beneden.',
        'Zijn er meer nummers dan rijen, dan komen er onderaan nieuwe rijen bij. Vul daar de code en de optiewaarde in. De naam wordt vanzelf het hoofdproduct met de optiewaarde, of wat je zelf intypt.',
        'Heb je alleen codes van subartikelen die nog niet bestaan? Plak ze bovenaan in het vak "Codes van nieuwe subartikelen". Elke code wordt een nieuwe rij onderaan de lijst en de bestaande rijen blijven zoals ze zijn. Een code die al in de lijst staat, wordt niet toegevoegd; dat zie je bij het vak.',
        'Kijk in de kolom "Melding". Een los artikel dat het nummer al heeft, wordt gekoppeld. Bij twijfel kies je "Koppelen" of "Toch nieuw". Gebruikt een groothandel hetzelfde nummer voor iets anders, maak de variant dan met "+ Nieuw subartikel" en zet het nummer daarna in de lijst.',
        'Heeft het hoofdproduct een PDF, dan staat er ook bij als een nummer volgens de PDF bij een andere variant hoort. Varianten die alleen in de PDF staan, staan onderaan met "Toevoegen" en "Niet voeren".',
        'Lees je bij "Specificaties" een PDF waarin codes per uitvoering staan, dan komen die als voorstel in de lege vakken. Controleer ze voor je opslaat. Staan er geen codes in de PDF, dan zie je dat boven de lijst.',
        'Klik op "Opslaan". Tot dat moment is er niets bewaard; met "Annuleren" gooi je alles weg. Met een PDF krijgt het blok "Specificaties" daarna een voorstel, dat je daar zelf controleert en opslaat.',
    ],
    modules: ['voorraad'],
    rights: ['artikelen.bewerken'],
);
