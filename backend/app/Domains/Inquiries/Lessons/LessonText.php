<?php

namespace App\Domains\Inquiries\Lessons;

use App\Domains\Inquiries\Inquiry;

/** Keeps customers out of a lesson (ADR 0194): it stays when the aanvraag is long gone, so nobody would clean it up. */
final class LessonText
{
    /** What is wrong with the text, for the one who types it; null when it can be kept. */
    public static function problem(string $text, ?Inquiry $inquiry = null): ?string
    {
        if (preg_match('/\S@\S+\.\S/', $text) === 1) {
            return 'Zet er geen e-mailadres in: een les blijft bewaard.';
        }
        if (preg_match('/(?:\+|\b0)(?:[\s.()-]*\d){9,}/', $text) === 1) {
            return 'Zet er geen telefoonnummer in: een les blijft bewaard.';
        }
        if (preg_match('/\b[1-9]\d{3}\s?[A-Z]{2}\b/', $text) === 1) {
            return 'Zet er geen postcode in: een les blijft bewaard.';
        }
        if ($inquiry === null) {
            return null;
        }
        // With the capital of the name: "tuin" is a normal word, also when the customer is called Tuin.
        preg_match_all('/\p{Lu}[\p{L}\'’-]{2,}/u', $inquiry->name.' '.($inquiry->customer->name ?? ''), $names);
        foreach (array_unique($names[0]) as $name) {
            if (preg_match('/(?<!\p{L})'.preg_quote($name, '/').'(?!\p{L})/u', $text) === 1) {
                return "Zet er geen naam in ({$name}): een les blijft bewaard.";
            }
        }

        return null;
    }
}
