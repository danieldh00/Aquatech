<?php

namespace App\Domains\Mail;

/**
 * Fills a mail text with {fields} into paragraphs and renders them, the way the old app did it
 * (hub/backend/src/platform/mail-layout.js `fillParagraphs` and `renderMail`): a paragraph whose fields are all empty
 * drops out, a filled value may hold its own paragraphs, and every paragraph becomes one `<p>` with line breaks.
 */
final class MailTemplate
{
    /**
     * The paragraphs of a template with the values filled in.
     *
     * @param  array<string, string|null>  $values
     * @return list<string>
     */
    public static function paragraphs(string $template, array $values): array
    {
        $result = [];
        foreach (preg_split('/\n{2,}/', $template) ?: [] as $paragraph) {
            preg_match_all('/\{([a-z_]+)\}/', $paragraph, $matches);
            $names = array_unique($matches[1]);
            $empty = array_filter($names, static fn (string $name): bool => trim((string) ($values[$name] ?? '')) === '');
            if ($names !== [] && count($empty) === count($names)) {
                continue;
            }
            $filled = (string) preg_replace_callback('/\{([a-z_]+)\}/', static fn (array $match): string => (string) ($values[$match[1]] ?? ''), $paragraph);
            foreach (preg_split('/\n{2,}/', $filled) ?: [] as $part) {
                if (trim($part) !== '') {
                    $result[] = trim($part);
                }
            }
        }

        return $result;
    }

    /**
     * A subject line from a template: filled, on one line, at most 200 characters.
     *
     * @param  array<string, string|null>  $values
     */
    public static function subject(string $template, array $values): string
    {
        $line = implode(' ', self::paragraphs(str_replace("\n", ' ', $template), $values));

        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[\x00-\x1f\x7f]+/', ' ', $line))), 0, 200);
    }

    /**
     * The paragraphs as e-mail HTML (escaped, a line break per new line). The transport puts them in the house style.
     *
     * @param  list<string>  $paragraphs
     */
    public static function html(array $paragraphs): string
    {
        return implode('', array_map(static fn (string $paragraph): string => '<p style="margin:0 0 14px">'.str_replace("\n", '<br>', e($paragraph)).'</p>', $paragraphs));
    }
}
