<?php

namespace App\Domains\Website\Seo;

use App\Domains\Audit\AuditLog;
use App\Domains\Website\Models\Page;
use App\Domains\Website\Pages\DatabasePages;
use App\Domains\Website\Pages\PageContent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/** The tab SEO-tips: what can be better on the website, the choices for the sitemap, and proposals of AI. */
final readonly class SeoController
{
    private const array CHOICES = ['show' => true, 'ignore' => false, 'undo' => null];

    public function __construct(private SeoTips $tips, private SeoSuggester $suggester) {}

    /** GET /api/website/seo: all tips, grouped by what is wrong, with the most important group first. */
    public function index(PageContent $content): JsonResponse
    {
        $report = $this->tips->all();
        $groups = [];
        foreach (Check::cases() as $check) {
            $pages = [];
            foreach ($report as $page) {
                $found = array_values(array_filter($page['tips'], static fn (array $tip): bool => $tip['check'] === $check->value));
                if ($found !== []) {
                    $pages[] = [
                        'kind' => $page['kind'], 'id' => $page['id'], 'label' => $page['label'],
                        'tips' => array_map(static fn (array $tip): array => ['place' => $tip['place'], 'detail' => $tip['detail']], $found),
                        'can_show' => $check === Check::NoLinks ? $page['ownAddress'] !== null : null,
                    ];
                }
            }
            if ($pages !== []) {
                $groups[] = [...SeoTips::describe($check), 'pages' => $pages];
            }
        }

        return new JsonResponse([
            'groups' => $groups,
            'chosen' => array_values(Page::query()->whereNotNull('on_sitemap')->orderBy('id')->get(['id', 'name', 'on_sitemap'])
                ->map(static fn (Page $page): array => ['id' => $page->id, 'label' => $page->shownName(), 'shown' => $page->on_sitemap])->all()),
            'total' => count($report),
            'without_tips' => count(array_filter($report, static fn (array $page): bool => $page['tips'] === [])),
            // Always made from the content, so there is nothing to generate.
            'sitemap' => count($content->sitemapPaths()),
        ]);
    }

    /** POST /api/website/seo/sitemap/{page}: puts a page that no link leads to on the sitemap, leaves it out, or takes that choice back. */
    public function choose(SitemapChoiceRequest $request, DatabasePages $site, AuditLog $audit, string $page): JsonResponse
    {
        $choice = $request->string('choice')->toString();
        $found = Page::query()->findOrFail($page);
        if (! $site->needsChoice($found)) {
            throw ValidationException::withMessages(['choice' => 'Deze pagina staat al vast op de website.']);
        }
        if ($choice === 'show' && $site->ownAddress($found) === null) {
            throw ValidationException::withMessages(['choice' => 'Het adres van deze pagina toont een andere pagina, dus een link heeft geen zin.']);
        }
        $found->update(['on_sitemap' => self::CHOICES[$choice]]);
        /** @var User $user */
        $user = $request->user();
        $audit->record('website.sitemap_choice', $user->id, ['name' => $found->shownName(), 'choice' => $choice]);

        return new JsonResponse(null, 204);
    }

    /** POST /api/website/seo/suggest/{kind}/{item}: nothing is saved, the user reads the proposal and puts it in the form. */
    public function suggest(SuggestRequest $request, string $kind, string $item): JsonResponse
    {
        return new JsonResponse($this->suggester->suggest("{$kind}:{$item}", $request->boolean('again')));
    }

    /** POST /api/website/seo/alt/{kind}/{item}: a proposal for the alt text of one photo in the texts of a page. */
    public function alt(SuggestRequest $request, string $kind, string $item): JsonResponse
    {
        return new JsonResponse(['alt' => $this->suggester->alt("{$kind}:{$item}", $request->string('path')->toString(), $request->boolean('again'))]);
    }
}
