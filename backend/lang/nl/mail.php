<?php

/*
 * Mail (ADR 0019, 0047): meldingen van de testmail en van het automatisch inrichten van Microsoft 365 in
 * Beheer > Koppelingen > Microsoft 365.
 */
return [
    'not_configured' => 'De mail is nog niet ingesteld. Vul de gegevens van Microsoft Graph in en sla ze op.',
    'test_queued' => 'Testmail in de wachtrij gezet naar :address. Komt hij niet binnen een paar minuten, controleer dan de gegevens.',
    'graph_setup' => [
        'manual_hint' => 'Gebruik anders de handmatige gegevens hieronder (app registreren in Microsoft Entra).',
        'unreachable' => 'Microsoft is niet bereikbaar vanaf de server. Controleer of de server naar buiten mag verbinden (HTTPS).',
        'no_code' => 'Microsoft gaf geen inlogcode.',
        'session_gone' => 'De inlogsessie bestaat niet meer. Start opnieuw.',
        'code_expired' => 'De code is verlopen. Start opnieuw.',
        'declined' => 'De inlog is geweigerd.',
        'refused' => 'Microsoft weigerde de inlog.',
        'refused_code' => 'Microsoft weigerde de inlog (AADSTS:code).',
        'no_organization' => 'Microsoft gaf de organisatie niet terug.',
        'no_mail_send' => 'De machtiging Mail.Send is niet gevonden in deze Microsoft-omgeving.',
        'no_secret' => 'Microsoft gaf het clientgeheim niet terug.',
        'foreign_app' => 'In deze Microsoft-omgeving bestaat al een app met de naam ":name" die niet door AquaTech is aangemaakt (of er zijn er meerdere). Hernoem of verwijder die in Entra en probeer opnieuw, of gebruik de handmatige gegevens hieronder.',
        'no_inquiries_app' => 'De app ":name" staat nog niet in deze Microsoft-omgeving. Die komt van het script dat de twee postvakken maakt (AquaTech-Aanvraag-postvakken.ps1). Draai dat eerst en probeer opnieuw.',
        'forbidden' => 'Microsoft weigerde :step:code. Log in met een account met de rol Globale beheerder (of Toepassingsbeheerder met Bevoorrechte-rolbeheerder) en probeer opnieuw, of gebruik de handmatige gegevens hieronder.',
        'step_failed' => 'Microsoft gaf een fout bij :step (:status):code.',
        'steps' => [
            'organization' => 'het opvragen van de organisatie',
            'graph' => 'het opvragen van Microsoft Graph',
            'find_app' => 'het zoeken naar de app',
            'create_app' => 'het aanmaken van de app',
            'principal' => 'het opvragen van de app-identiteit',
            'create_principal' => 'het aanmaken van de app-identiteit',
            'update_app' => 'het bijwerken van de app',
            'sign_in_consent' => 'het geven van toestemming voor het inloggen',
            'mail_send' => 'het verlenen van de machtiging Mail.Send',
            'secret' => 'het aanmaken van het clientgeheim',
        ],
        'aadsts' => [
            '65002' => 'Microsoft staat deze inlog-app niet meer toe voor het aanmaken van een app-registratie (AADSTS65002).',
            '65001' => 'Er is nog geen toestemming gegeven voor de inlog-app. Log in als Globale beheerder en geef toestemming voor de organisatie (AADSTS65001).',
            '90094' => 'Er is beheerderstoestemming nodig. Log in als Globale beheerder en geef toestemming voor de organisatie (AADSTS90094).',
            '90095' => 'Er is beheerderstoestemming nodig. Log in als Globale beheerder en geef toestemming voor de organisatie (AADSTS90095).',
            '700016' => 'De inlog-app is niet bekend in deze Microsoft-omgeving (AADSTS700016).',
            '50105' => 'Dit account heeft geen toegang tot de inlog-app in deze omgeving (AADSTS50105).',
            '53003' => 'Een beleid voor voorwaardelijke toegang blokkeert deze inlog (AADSTS53003).',
            '50076' => 'Microsoft vraagt voor dit account meervoudige verificatie (MFA) (AADSTS50076); rond die af op de Microsoft-pagina en probeer opnieuw.',
        ],
    ],
];
