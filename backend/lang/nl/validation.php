<?php

/*
 * Dutch validation messages for the rules this API uses. The SPA shows them per field from `errors`.
 * Add a rule here when a FormRequest starts using it; unknown rules fall back to English (lang/en via the framework).
 */
return [
    'accepted' => ':Attribute moet geaccepteerd worden.',
    'after' => ':Attribute moet na :date liggen.',
    'after_or_equal' => ':Attribute moet op of na :date liggen.',
    'alpha_dash' => ':Attribute mag alleen letters, cijfers, streepjes en underscores bevatten.',
    'array' => ':Attribute moet een lijst zijn.',
    'before' => ':Attribute moet vóór :date liggen.',
    'before_or_equal' => ':Attribute moet op of vóór :date liggen.',
    'between' => [
        'array' => ':Attribute moet tussen :min en :max items bevatten.',
        'numeric' => ':Attribute moet tussen :min en :max liggen.',
        'string' => ':Attribute moet tussen :min en :max tekens lang zijn.',
    ],
    'boolean' => ':Attribute moet waar of onwaar zijn.',
    'confirmed' => 'De bevestiging van :attribute komt niet overeen.',
    'current_password' => 'Het wachtwoord is onjuist.',
    'date' => ':Attribute is geen geldige datum.',
    'different' => ':Attribute en :other moeten verschillen.',
    'email' => ':Attribute moet een geldig e-mailadres zijn.',
    'enum' => 'De gekozen :attribute is ongeldig.',
    'exists' => 'De gekozen :attribute bestaat niet.',
    'in' => 'De gekozen :attribute is ongeldig.',
    'integer' => ':Attribute moet een geheel getal zijn.',
    'max' => [
        'array' => ':Attribute mag niet meer dan :max items bevatten.',
        'numeric' => ':Attribute mag niet groter zijn dan :max.',
        'string' => ':Attribute mag niet langer zijn dan :max tekens.',
    ],
    'min' => [
        'array' => ':Attribute moet minstens :min items bevatten.',
        'numeric' => ':Attribute moet minstens :min zijn.',
        'string' => ':Attribute moet minstens :min tekens lang zijn.',
    ],
    'numeric' => ':Attribute moet een getal zijn.',
    'password' => [
        'letters' => ':Attribute moet minstens één letter bevatten.',
        'mixed' => ':Attribute moet minstens één hoofdletter en één kleine letter bevatten.',
        'numbers' => ':Attribute moet minstens één cijfer bevatten.',
        'symbols' => ':Attribute moet minstens één symbool bevatten.',
        'uncompromised' => 'Dit :attribute komt voor in een bekend datalek. Kies een ander.',
    ],
    'prohibited' => ':Attribute is niet toegestaan.',
    'regex' => 'Het formaat van :attribute is ongeldig.',
    'required' => ':Attribute is verplicht.',
    'required_if' => ':Attribute is verplicht als :other :value is.',
    'required_with' => ':Attribute is verplicht als :values is ingevuld.',
    'same' => ':Attribute en :other moeten gelijk zijn.',
    'size' => [
        'array' => ':Attribute moet :size items bevatten.',
        'numeric' => ':Attribute moet :size zijn.',
        'string' => ':Attribute moet :size tekens lang zijn.',
    ],
    'string' => ':Attribute moet tekst zijn.',
    'unique' => ':Attribute is al in gebruik.',
    'url' => ':Attribute moet een geldige URL zijn.',
    'uuid' => ':Attribute moet een geldige UUID zijn.',

    'attributes' => [
        'code' => 'code',
        'current_password' => 'huidig wachtwoord',
        'description' => 'omschrijving',
        'email' => 'e-mailadres',
        'name' => 'naam',
        'password' => 'wachtwoord',
        'recovery_code' => 'herstelcode',
        'status' => 'status',
        'title' => 'titel',
    ],
];
