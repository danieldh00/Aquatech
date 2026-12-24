<?php

namespace App\Domains\Webshop\Storefront\Models;

use App\Domains\Webshop\Content\BlockSanitizer;
use App\Domains\Webshop\Content\ContentRefused;
use App\Domains\Webshop\Content\ContentSanitizer;
use App\Domains\Webshop\Content\HomeBlocks;
use Illuminate\Http\Request;

/**
 * The view model of a page while it is being edited (ADR 0177). It is built by the same code as the page in the shop, for a
 * visitor who is not signed in, so the editor shows what visitors will see. Two differences: every block that was sent
 * comes back in its place (one with nothing to show as `{type: 'empty'}`), and links start at the shop root.
 *
 * @phpstan-import-type Input from CmsPageModel
 */
final class ContentPreview
{
    public function __construct(private readonly ShopPublicContent $content, private readonly ShopModelSource $source, private readonly ShopPageState $state) {}

    /**
     * The start page.
     *
     * @param  array<array-key, mixed>  $fields
     * @return array{component: 'home', model: array<string, mixed>}
     *
     * @throws ContentRefused
     */
    public function home(array $fields): array
    {
        $input = $this->input();
        $input['content']['home'] = [...HomeBlocks::clean([...$fields, 'blocks' => []]), 'blocks' => self::blocks($fields)];

        return ['component' => 'home', 'model' => self::withPlaces([...HomePageModel::of($input), 'root' => '/'], $fields)];
    }

    /**
     * A page: information page, article or landing page. A page without a title yet is drawn with a stand-in.
     *
     * @param  array<array-key, mixed>  $fields
     * @return array{component: 'cms', model: array<string, mixed>}
     *
     * @throws ContentRefused
     */
    public function page(string $slug, array $fields): array
    {
        $title = ContentSanitizer::text($fields['title'] ?? null, 120);
        $page = [...ContentSanitizer::page($slug, [...$fields, 'title' => $title === '' ? 'Pagina zonder titel' : $title, 'blocks' => []]), 'blocks' => self::blocks($fields)];
        $input = $this->input();
        $model = match (ShopKnowledge::typeOf($page)) {
            'artikel' => CmsPageModel::article($page, $input),
            'landing' => CmsPageModel::landing($page, $input),
            ContentSanitizer::PLACE => PlacePages::page($page, [...$input, 'content' => [...$input['content'], 'placeTemplate' => $this->content->preview()['placeTemplate']]]),
            ContentSanitizer::PLACE_TEMPLATE => PlacePages::template($page, $input),
            default => CmsPageModel::content($page, $input),
        };

        return ['component' => 'cms', 'model' => self::withPlaces([...$model, 'root' => '/'], $fields)];
    }

    /**
     * The blocks as sent, cleaned, each in its place.
     *
     * @param  array<array-key, mixed>  $fields
     * @return list<array<string, mixed>>
     *
     * @throws ContentRefused
     */
    private static function blocks(array $fields): array
    {
        $raw = is_array($fields['blocks'] ?? null) ? array_values($fields['blocks']) : [];
        BlockSanitizer::refuseTooMuch($raw);
        $blocks = [];
        foreach (BlockSanitizer::each($raw) as $index => $block) {
            $given = $raw[$index];
            $type = is_array($given) && is_string($given['type'] ?? null) && in_array($given['type'], BlockSanitizer::TYPES, true) ? $given['type'] : '';
            $blocks[] = $block ?? ['type' => 'empty', 'of' => $type, 'note' => ''];
        }

        return $blocks;
    }

    /**
     * Adds `at` to a block of which some items are not shown (an empty column, a banner without a picture): the places of
     * the shown items in what was sent, so the editor knows which one a click is about.
     *
     * @param  array<string, mixed>  $model
     * @param  array<array-key, mixed>  $fields
     * @return array<string, mixed>
     */
    private static function withPlaces(array $model, array $fields): array
    {
        $raw = is_array($fields['blocks'] ?? null) ? array_values($fields['blocks']) : [];
        $page = is_array($model['page'] ?? null) ? $model['page'] : [];
        $blocks = [];
        foreach (ShopKnowledge::listOf($page['blocks'] ?? null) as $index => $block) {
            $given = $raw[$index] ?? null;
            $items = is_array($given) && is_array($given['items'] ?? null) ? array_values($given['items']) : [];
            if (is_array($given) && isset($block['items'])) {
                $shown = array_keys(array_filter($items, static fn (mixed $item): bool => BlockSanitizer::block([...$given, 'items' => [$item]]) !== null));
                $block += count($shown) === count($items) ? [] : ['at' => $shown];
            }
            $blocks[] = $block;
        }

        return [...$model, 'page' => [...$page, 'blocks' => $blocks]];
    }

    /**
     * What a visitor without an account gets, with the published header, menu and footer around it.
     *
     * @return Input
     */
    private function input(): array
    {
        $catalogue = $this->source->catalogue();

        /** @var list<array<string, mixed>> $groups */
        $groups = $catalogue['groups'];

        return [
            'content' => $this->content->published(),
            'shop' => $this->state->flags(Request::create('/')),
            'groups' => $groups,
            'catalogue' => $catalogue,
            'plannerOn' => $this->state->plannerOn(),
            'version' => ShopModelSource::assetVersion(),
            'today' => ShopModelSource::today(),
            'editing' => true,
        ];
    }
}
