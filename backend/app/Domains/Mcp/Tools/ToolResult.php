<?php

namespace App\Domains\Mcp\Tools;

/**
 * The answer of a tool: as text (JSON) and as structured data. An error is an answer the AI reads and reacts to, not a
 * protocol error.
 */
final class ToolResult
{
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
     * @param  array<string, mixed>  $data
     */
    private static function encode(array $data): string
    {
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }
}
