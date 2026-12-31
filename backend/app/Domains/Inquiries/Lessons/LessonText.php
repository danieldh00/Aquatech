<?php

namespace App\Domains\Inquiries\Lessons;

use App\Domains\Inquiries\Inquiry;

/** Keeps customers out of a lesson (ADR 0194): it stays when the aanvraag is long gone, so nobody would clean it up. */
final class LessonText
{
    /** Parts of a name that are normal words, also with a capital. */
    private const array PARTICLES = ['van', 'von', 'der', 'den', 'het', 'ten', 'ter', 'voor'];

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
        // Many people type their own name without one, or in capitals only.
        $known = $inquiry->name === Inquiry::UNKNOWN_SENDER ? '' : $inquiry->name;
        preg_match_all('/\p{L}[\p{L}\'’-]{2,}/u', implode(' ', [$known, $inquiry->customer->name ?? '', $inquiry->customer->company_name ?? '']), $names);
        foreach (array_unique($names[0]) as $name) {
            if (in_array(mb_strtolower($name), self::PARTICLES, true)) {
                continue;
            }
            $forms = array_filter([$name, mb_convert_case($name, MB_CASE_TITLE), mb_strtoupper($name)], static fn (string $form): bool => preg_match('/^\p{Lu}/u', $form) === 1);
            foreach (array_unique($forms) as $form) {
                if (preg_match('/(?<!\p{L})'.preg_quote($form, '/').'(?!\p{L})/u', $text) === 1) {
                    return "Zet er geen naam in ({$form}): een les blijft bewaard.";
                }
            }
        }

        return null;
    }
}
