<?php

namespace App\Domains\Mcp\Tools;

use App\Domains\Mcp\ArticleCatalogue;
use App\Domains\Mcp\McpCall;

/** zoek_artikelen: articles with sale price excl. VAT, VAT rate and free stock, on code or words in the name. */
final class FindArticlesTool implements McpTool
{
    public function __construct(private readonly ArticleCatalogue $catalogue) {}

    public function name(): string
    {
        return 'zoek_artikelen';
    }

    public function scopes(): array
    {
        return ['artikelen.lezen'];
    }

    public function rights(): array
    {
        return ['offertes.inzien', 'artikelen.inzien', 'werkorders.inzien'];
    }

    public function kind(): string
    {
        return 'lezen';
    }

    public function definition(): array
    {
        return [
            'title' => 'Artikelen zoeken',
            'description' => 'Zoekt artikelen in het assortiment van AquaTech op code of woorden in de naam (bijv. "pop-up sproeier", "PE buis 25", "beregeningscomputer"). Geeft code, naam, eenheid, verkoopprijs excl. btw, btw-tarief en beschikbare voorraad.',
            'inputSchema' => [
                'type' => 'object',
                'properties' => [
                    'zoekterm' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 100],
                    'maxResultaten' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 25, 'default' => 10],
                ],
                'required' => ['zoekterm'], 'additionalProperties' => false,
            ],
            'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
        ];
    }

    public function run(array $arguments, McpCall $call): array
    {
        if (! ToolLimits::allow('zoeken', $call)) {
            return ToolResult::error(ToolLimits::READS_LIMITED);
        }
        $search = ToolInput::text($arguments['zoekterm'] ?? null, 100);
        if ($search === '') {
            return ToolResult::error('Geef een zoekterm.');
        }
        $limit = ToolInput::int($arguments['maxResultaten'] ?? null, 1, 25, 10);
        $found = $this->catalogue->search($search, $limit);
        $items = $found['items'];
        $count = count($items);
        $exact = $found['all_words'] && ($count === 1 || ($count > 1 && ToolInput::fold($items[0]['code']) === ToolInput::fold($search)));

        $result = ['artikelen' => array_map(ArticleCatalogue::view(...), $items), 'aantal' => $count];
        if (! $exact) {
            $result += $count > 0 && ! $found['all_words']
                ? ['keuzeNodig' => true, 'vraag' => 'Geen artikel met alle zoekwoorden. Vraag de gebruiker welk artikel bedoeld is; kies niet zelf.']
                : ToolResult::choiceHint($count, 'artikel', 'Vraag de gebruiker welk artikel hij bedoelt, of laat hem iets anders omschrijven. Verzin geen artikelcode.', $limit);
        }
        if ($count > 0 && ! $found['all_words']) {
            $result['let_op'] = 'Geen artikel met alle zoekwoorden; dit zijn de beste gedeeltelijke treffers. Twijfel je, zet dan twijfel=true bij de regel.';
        }

        return ToolResult::ok($result);
    }
}
