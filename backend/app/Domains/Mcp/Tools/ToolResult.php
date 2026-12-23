<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Team\SensitiveData;
use App\Models\User;

/**
 * The answer of a tool: as text (JSON) and as structured data. An error is an answer the AI reads and reacts to, not a
 * protocol error.
 */
final class ToolResult
{
    /** @var array<string, list<string>> The answer fields per sensitive-data right. No tool gives cost prices or margins. */
    private const array SENSITIVE = [
        SensitiveData::ARTICLE_PRICE => ['prijsExclBtw', 'prijsInclBtw', 'offerteprijsExclBtw', 'webshop'],
        SensitiveData::PROJECT => ['totaalInclBtw', 'totaalExclBtw', 'totaalMateriaalExclBtw', 'bedragInclBtw', 'openstaand', 'teLaat', 'totaalOpenstaand', 'totaalTeLaat', 'uurtarief'],
        SensitiveData::CONTACT => ['email', 'telefoon'],
    ];

    /**
     * @param  array<string, mixed>  $data
     * @return array{content: list<array{type: string, text: string}>, structuredContent: array<string, mixed>, isError: bool}
     */
    public static function ok(array $data): array
    {
        return ['content' => [['type' => 'text', 'text' => self::encode($data)]], 'structuredContent' => $data, 'isError' => false];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array{content: list<array{type: string, text: string}>, structuredContent: array<string, mixed>, isError: bool}
     */
    public static function error(string $message, array $extra = []): array
    {
        $data = ['fout' => $message, ...$extra];

        return ['content' => [['type' => 'text', 'text' => self::encode($data)]], 'structuredContent' => $data, 'isError' => true];
    }

    /**
     * The answer without the sensitive data the user has no right for (ADR 0168), in the text and in the structured data.
     *
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    public static function visibleTo(User $user, array $result): array
    {
        $hidden = [];
        foreach (self::SENSITIVE as $right => $fields) {
            if (SensitiveData::hides($right, $user)) {
                array_push($hidden, ...$fields);
            }
        }
        $data = $result['structuredContent'] ?? null;
        if ($hidden === [] || ! is_array($data)) {
            return $result;
        }
        $data = self::without($data, array_fill_keys($hidden, true));

        return [...$result, 'content' => [['type' => 'text', 'text' => self::encode($data)]], 'structuredContent' => $data];
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  array<string, true>  $hidden
     * @return array<array-key, mixed>
     */
    private static function without(array $data, array $hidden): array
    {
        return array_map(static fn (mixed $value): mixed => is_array($value) ? self::without($value, $hidden) : $value, array_diff_key($data, $hidden));
    }

    /**
     * A hint for the AI when a search does not lead to one clear result: more than one hit or none.
     *
     * @return array<string, mixed>
     */
    public static function choiceHint(int $count, string $noun, string $ifNone, int $cap): array
    {
        if ($count === 1) {
            return [];
        }
        if ($count === 0) {
            return ['keuzeNodig' => true, 'vraag' => "Geen {$noun} gevonden. {$ifNone}"];
        }
        if ($count >= $cap) {
            return ['keuzeNodig' => true, 'vraag' => "Er zijn {$cap} of meer mogelijke treffers; alleen de eerste {$cap} worden getoond. Vraag de gebruiker om de zoekterm te verfijnen; kies niet zelf."];
        }

        return ['keuzeNodig' => true, 'vraag' => "Er zijn {$count} mogelijke treffers. Vraag de gebruiker welke bedoeld wordt; kies niet zelf."];
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    private static function encode(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }
}
