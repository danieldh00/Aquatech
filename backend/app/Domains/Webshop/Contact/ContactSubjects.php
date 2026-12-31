<?php

namespace App\Domains\Webshop\Contact;

use App\Domains\Inquiries\Inquiry;

/**
 * The subjects a visitor picks on the contact page of the shop (ADR 0124): kinds of an aanvraag. The key travels in
 * the form; the label goes into the mail.
 */
final class ContactSubjects
{
    /** @var array<string, string> */
    public const array ALL = Inquiry::SUBJECTS;

    public static function labelOf(string $key): string
    {
        return self::ALL[$key] ?? self::ALL['anders'];
    }
}
