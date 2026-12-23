<?php

/*
 * Dutch texts of the Settings domain (Beheer > Instellingen, Modules, Kleuren, Documentopmaak).
 */
return [
    'unknown' => 'Onbekende instelling.',
    'admin_only' => 'Alleen een beheerder kan dit wijzigen.',
    'invalid' => 'Ongeldige waarde.',
    'bool' => 'Kies aan of uit.',
    'int' => 'Kies een geheel getal van :min tot :max.',
    'choice' => 'Kies een van de mogelijkheden.',
    'url' => 'Geef een https-adres zonder inloggegevens (http alleen voor localhost), hoogstens :max tekens.',
    'secret_length' => 'Minimaal :min en hoogstens :max tekens.',

    'module_unknown' => 'Onbekende module.',
    'module_off' => 'Deze module staat uit. Zet hem aan in Beheer > Modules.',

    'color' => 'Geef een kleur als #rrggbb.',
    'theme_too_light' => 'Te licht voor witte tekst (contrast :ratio:1, minimaal :minimum:1). Kies een donkerdere kleur.',

    'logo_invalid' => 'Het logo moet een PNG zijn van hoogstens 300 kB en 2400 pixels per zijde.',
    'logo_missing' => 'Kies een logo of een andere logokeuze.',
    'iban_right' => 'Voor een andere IBAN is het recht Facturen (volledig) nodig: klanten betalen op deze rekening.',
    'header_too_light' => 'De kopkleur is te licht: witte tekst moet er goed op leesbaar blijven.',

    'ai_test_no_key' => 'Er is nog geen API-sleutel ingesteld. Vul een sleutel in en sla hem op.',
    'ai_test_refused' => 'De API-sleutel wordt geweigerd. Controleer of je de hele sleutel hebt gekopieerd.',
    'ai_test_forbidden' => 'Deze API-sleutel heeft geen toegang tot de AI-dienst.',
    'ai_test_model' => 'Het gekozen model is niet beschikbaar voor deze sleutel. Kies een ander model.',
    'ai_test_unreachable' => 'De AI-dienst is nu niet bereikbaar. Probeer het straks opnieuw.',
];
