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

        return ['component' => 'home', 'model' => [...HomePageModel::of($input), 'root' => '/']];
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
            default => CmsPageModel::content($page, $input),
        };

        return ['component' => 'cms', 'model' => [...$model, 'root' => '/']];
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
            'version' => ShopModelSource::version(),
            'today' => ShopModelSource::today(),
            'editing' => true,
        ];
    }
}
