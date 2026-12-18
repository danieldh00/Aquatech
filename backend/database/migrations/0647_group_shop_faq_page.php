<?php

use App\Domains\Webshop\Content\ContentSanitizer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Groups the default FAQ page (made by migration 0645) by topic and adds a contact call-to-action at the bottom. Only a page
 * nobody edited or published through Beheer is touched (no user on the row), and only questions of the default text get a
 * topic. Pickup is deliberately not mentioned.
 */
return new class extends Migration
{
    private const KEY = 'page:veelgestelde-vragen';

    private const TOPICS = [
        'Hoe worden bestellingen bezorgd?' => 'Bezorgen',
        'Wat als een artikel niet leverbaar blijkt?' => 'Bezorgen',
        'Zijn de prijzen inclusief btw?' => 'Betalen & btw',
        'Kan ik een bestelling retourneren?' => 'Retourneren',
        'Wie betaalt het terugsturen en wanneer krijg ik mijn geld terug?' => 'Retourneren',
        'Wat als een artikel defect is?' => 'Defect & klachten',
        'Ik heb een klacht, wat nu?' => 'Defect & klachten',
        'Hoe bereik ik jullie?' => '', // Replaced by the contact call-to-action below.
    ];

    public function up(): void
    {
        $rows = DB::table('shop_content')->where('key', self::KEY)->whereNull('updated_by')->whereNull('published_by')->get(['id', 'published']);
        foreach ($rows as $row) {
            $page = json_decode(is_string($row->published) ? $row->published : '', true);
            $blocks = is_array($page) && is_array($page['blocks'] ?? null) ? $page['blocks'] : [];
            $block = $blocks[0] ?? null;
            if (! is_array($block) || ($block['type'] ?? null) !== 'faq' || count($blocks) !== 1 || ! is_array($block['items'] ?? null)) {
                continue;
            }
            $items = [];
            foreach ($block['items'] as $item) {
                $question = is_array($item) && is_string($item['question'] ?? null) ? $item['question'] : '';
                $topic = self::TOPICS[$question] ?? null;
                if ($topic === null) {
                    continue 2; // The text was changed: leave the page alone.
                }
                if ($topic !== '' && is_array($item)) {
                    $items[] = ['topic' => $topic, ...$item];
                }
            }
            $page['blocks'] = [
                ['type' => 'faq', 'title' => '', 'items' => $items],
                ['type' => 'cta', 'title' => 'Staat je vraag er niet bij?', 'text' => 'Mail info@aquatechshop.nl of bel 06 47212019.', 'button' => 'Neem contact op', 'link' => 'contact/'],
            ];
            $json = json_encode(ContentSanitizer::page('veelgestelde-vragen', $page), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            DB::table('shop_content')->where('id', $row->id)->update(['draft' => $json, 'published' => $json, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Grouping is cosmetic; nothing to undo.
    }
};
