<?php

namespace App\Domains\Webshop\Contact;

/**
 * The subjects a visitor picks on the contact page of the shop (ADR 0124). The key travels in the form; the label goes
 * into the mail. The Node shop keeps the same list (webshop/contact.js).
 */
final class ContactSubjects
{
    /** @var array<string, string> */
    public const array ALL = [
        'bestelling' => 'Vraag over een bestelling',
        'product' => 'Vraag over een product',
        'advies' => 'Advies voor een project',
        'retour' => 'Retour of klacht',
        'anders' => 'Iets anders',
    ];

    public static function labelOf(string $key): string
    {
        return self::ALL[$key] ?? self::ALL['anders'];
    }
}
