<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Composition\Compositions;
use App\Domains\Audit\AuditLog;
use App\Domains\Stock\PhaseOut;
use App\Domains\Webshop\BulkShopTerms;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Archives, restores or changes a selection of articles in one go. Every article is judged on its own: one that cannot
 * be done stays as it is and comes back in `blocked` with the reason. An article group counts as one selected row but
 * is archived only when none of its sub-articles stays active, so the group is never archived with active sub-articles
 * (TAK-0009). A sub-article follows its group for category and unit, so those are set on the group.
 */
final class BulkArticlesController
{
    /** Columns a sub-article takes over from its group (UpdateArticleController). */
    private const array FOLLOWS_GROUP = ['category_id', 'unit'];

    /** How many articles the check step lists; the counts are for all of them. */
    private const int PREVIEW_ROWS = 25;

    public function __invoke(BulkArticlesRequest $request, AuditLog $audit, BulkShopTerms $shopTerms, Compositions $compositions, PhaseOut $phaseOut, PhaseOutFacts $facts): JsonResponse
    {
        return DB::transaction(function () use ($request, $audit, $shopTerms, $compositions, $phaseOut, $facts): JsonResponse {
            // A composition that is saved meanwhile is seen by the check (Melding: TAK-0455). Before any row lock, the order of
            // saving an article.
            if (($request->action() !== BulkArticlesRequest::SET || $request->has('phase_out')) && ! $request->isPreview()) {
                $compositions->lock();
            }

            if (! $request->isPreview()) {
                $phaseOut->later();
            }

            return $this->change($request, $audit, $shopTerms, $compositions, $facts);
        });
    }

    /** Judges every selected article and stores or only shows the change. */
    private function change(BulkArticlesRequest $request, AuditLog $audit, BulkShopTerms $shopTerms, Compositions $compositions, PhaseOutFacts $facts): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $action = $request->action();
        $ids = $request->ids();

        $found = [];
        foreach (Article::query()->select(['id', 'code', 'name', 'is_group', 'group_id', 'archived_at', 'stock_managed', 'phase_out'])->whereIn('id', $ids)->get() as $article) {
            $found[$article->id] = $article;
        }
        $selected = array_flip($ids);
        $usedIn = $action === BulkArticlesRequest::ARCHIVE ? $compositions->usedIn($ids) : [];

        /** @var array<string, int> $activeSubs Sub-articles per selected group that stay active: not selected, or refused as part of a composed product. */
        $activeSubs = [];
        $groupIds = array_keys(array_filter($found, static fn (Article $article): bool => $article->is_group));
        if ($groupIds !== []) {
            foreach (Article::query()->select(['id', 'group_id'])->whereIn('group_id', $groupIds)->whereNull('archived_at')->get() as $sub) {
                if (! isset($selected[$sub->id]) || isset($usedIn[$sub->id])) {
                    $activeSubs[(string) $sub->group_id] = ($activeSubs[(string) $sub->group_id] ?? 0) + 1;
                }
            }
        }

        /** @var array<string, true> $archivedGroups Groups that stay archived and are not restored in this call. */
        $archivedGroups = [];
        $parentIds = array_values(array_unique(array_filter(array_map(static fn (Article $article): ?string => $article->group_id, $found))));
        if ($action === BulkArticlesRequest::RESTORE && $parentIds !== []) {
            foreach (Article::query()->select(['id'])->whereIn('id', $parentIds)->whereNotNull('archived_at')->get() as $parent) {
                if (! isset($selected[$parent->id])) {
                    $archivedGroups[$parent->id] = true;
                }
            }
        }

        $blocked = [];
        $change = [];
        $changes = $request->changes();
        $terms = $request->termsChanges();
        $composed = ($changes['phase_out'] ?? false) === true ? $compositions->partsOf($ids) : [];
        $restoreProblems = $action === BulkArticlesRequest::RESTORE ? $this->restoreProblems($found, $archivedGroups, $compositions) : [];
        foreach ($ids as $id) {
            $article = $found[$id] ?? null;
            $reason = match (true) {
                $article === null => ArticleText::get('bulk_not_found'),
                $action === BulkArticlesRequest::ARCHIVE && $article->is_group && ($activeSubs[$article->id] ?? 0) > 0 => ArticleText::get('bulk_group_has_active_subs'),
                isset($usedIn[$id]) => ArticleText::get('composition_in_use', ['codes' => implode(', ', $usedIn[$id])]),
                $action === BulkArticlesRequest::RESTORE && $article->group_id !== null && isset($archivedGroups[$article->group_id]) => ArticleText::get('bulk_group_archived'),
                isset($restoreProblems[$id]) => $restoreProblems[$id],
                $action === BulkArticlesRequest::SET && $article->group_id !== null && array_intersect(array_keys($changes), self::FOLLOWS_GROUP) !== [] => ArticleText::get('bulk_follows_group'),
                $action === BulkArticlesRequest::SET && $article->is_group && array_key_exists('stock_managed', $changes) => ArticleText::get('bulk_group_no_stock'),
                // As the article form: a group never carries "Laten leveren door leverancier", its sub-articles do (TAK-0145).
                $action === BulkArticlesRequest::SET && $article->is_group && ($changes['supplier_delivers'] ?? false) === true => ArticleText::get('bulk_group_no_supplier_delivers'),
                // The same rules as the article form (Melding: TAK-0589).
                $action === BulkArticlesRequest::SET && $article->is_group && ($changes['phase_out'] ?? false) === true => ArticleText::get('bulk_group_no_phase_out'),
                isset($composed[$id]) => ArticleText::get('phase_out_composed'),
                $action === BulkArticlesRequest::SET && ($changes['phase_out'] ?? $article->phase_out) === true && ($changes['stock_managed'] ?? $article->stock_managed) !== true => ArticleText::get('phase_out_needs_stock'),
                default => null,
            };
            if ($reason !== null) {
                $blocked[] = ['id' => $id, 'code' => $article->code ?? '', 'name' => $article->name ?? '', 'reason' => $reason];
            } elseif ($action === BulkArticlesRequest::SET || ($article->archived_at === null) === ($action === BulkArticlesRequest::ARCHIVE)) {
                // What is already archived keeps its archive time: a group comes back with the sub-articles of that time (Melding: TAK-0459).
                $change[] = $id;
            }
        }

        if ($request->isPreview()) {
            return new JsonResponse([
                'action' => $action,
                'changing' => count($change),
                'blocked' => $blocked,
                'phase_out' => ($changes['phase_out'] ?? false) === true ? $facts->ofAll($change) : null,
                'rows' => $action === BulkArticlesRequest::SET ? $this->previewRows(array_slice($change, 0, self::PREVIEW_ROWS), $changes, $terms, $shopTerms) : [],
            ]);
        }

        $this->write($action, $change, $changes, $terms, $found, $shopTerms);
        $audit->record('articles.bulk', $actor->id, ['action' => $action, 'done' => count($change), 'blocked' => count($blocked)]);

        return new JsonResponse(['action' => $action, 'done' => count($change), 'blocked' => $blocked]);
    }

    /**
     * Stores the change for the articles that passed the check.
     *
     * @param  list<string>  $change
     * @param  array<string, mixed>  $changes
     * @param  array{brand?: string|null, promo?: array{kind: string, value: int, from: string|null, until: string|null}|null}  $terms
     * @param  array<string, Article>  $found
     */
    private function write(string $action, array $change, array $changes, array $terms, array $found, BulkShopTerms $shopTerms): void
    {
        if ($change === []) {
            return;
        }
        if ($action === BulkArticlesRequest::SET) {
            if ($changes !== []) {
                Article::query()->whereIn('id', $change)->update($changes);
            }
            $shopTerms->apply($change, $terms);
            $inherited = array_intersect_key($changes, array_flip(self::FOLLOWS_GROUP));
            $groups = array_values(array_filter($change, static fn (string $id): bool => $found[$id]->is_group));
            if ($inherited !== [] && $groups !== []) {
                Article::query()->whereIn('group_id', $groups)->update($inherited);
            }

            return;
        }
        $archive = $action === BulkArticlesRequest::ARCHIVE;
        $now = now();
        Article::query()->whereIn('id', $change)->update($archive ? ['archived_at' => $now] : PhaseOut::byHand());
        $groups = array_values(array_filter($change, static fn (string $id): bool => $found[$id]->is_group));
        if ($groups !== [] && ! $archive) {
            // Sub-articles that were archived together with their group come back with it.
            foreach ($groups as $groupId) {
                $archivedAt = $found[$groupId]->archived_at;
                if ($archivedAt !== null) {
                    Article::query()->where('group_id', $groupId)->where('archived_at', $archivedAt)->update(PhaseOut::byHand());
                }
            }
        }
    }

    /**
     * Why a selected article cannot come back because of its composition (Melding: TAK-0373). Sub-articles that come back
     * with their group count for the group, also when they are selected themselves; the selected sub-articles of a refused
     * group are refused too. What is refused does not come back, which can in turn refuse another product.
     *
     * @param  array<string, Article>  $found
     * @param  array<string, true>  $archivedGroups
     * @return array<string, string>
     */
    private function restoreProblems(array $found, array $archivedGroups, Compositions $compositions): array
    {
        // Each article that comes back, with the selected row that brings it back.
        $restoring = [];
        foreach ($found as $id => $article) {
            if ($article->archived_at !== null && ! isset($archivedGroups[$article->group_id ?? ''])) {
                $restoring[$id] = $id;
            }
        }
        $groups = array_keys(array_filter($found, static fn (Article $article): bool => $article->is_group && $article->archived_at !== null));
        foreach ($groups === [] ? [] : Article::query()->select(['id', 'group_id', 'archived_at'])->whereIn('group_id', $groups)->whereNotNull('archived_at')->get() as $sub) {
            $archivedAt = $sub->group_id === null ? null : $found[$sub->group_id]->archived_at;
            if ($sub->group_id !== null && $archivedAt !== null && $sub->archived_at?->equalTo($archivedAt) === true) {
                $restoring[$sub->id] = $sub->group_id;
            }
        }
        $problems = [];
        while (($refused = $compositions->restoreProblems(array_keys($restoring))) !== []) {
            foreach ($refused as $id => $problem) {
                $problems[$restoring[$id]] ??= $problem;
                if (isset($found[$id])) {
                    $problems[$id] ??= $problem;
                }
            }
            foreach ($found as $id => $article) {
                if ($article->archived_at !== null && $article->group_id !== null && isset($problems[$article->group_id])) {
                    $problems[$id] ??= ArticleText::get('bulk_group_archived');
                }
            }
            $restoring = array_filter($restoring, static fn (string $row, string $id): bool => ! isset($problems[$row]) && ! isset($problems[$id]), ARRAY_FILTER_USE_BOTH);
        }

        return $problems;
    }

    /**
     * Old and new value per article for the fields that change, for the check step.
     *
     * @param  list<string>  $ids
     * @param  array<string, mixed>  $changes
     * @param  array{brand?: string|null, promo?: array{kind: string, value: int, from: string|null, until: string|null}|null}  $terms
     * @return list<array{id: string, code: string, name: string, fields: list<array{field: string, before: mixed, after: mixed}>}>
     */
    private function previewRows(array $ids, array $changes, array $terms, BulkShopTerms $shopTerms): array
    {
        if ($ids === []) {
            return [];
        }
        $current = $terms === [] ? [] : $shopTerms->current($ids);
        $rows = [];
        foreach (Article::query()->select(['id', 'code', 'name', ...array_keys($changes)])->whereIn('id', $ids)->orderBy('code')->get() as $article) {
            $fields = [];
            foreach ($changes as $column => $after) {
                $fields[] = ['field' => $column, 'before' => $article->getAttribute($column), 'after' => $after];
            }
            foreach ($terms as $key => $after) {
                $fields[] = ['field' => $key, 'before' => $current[$article->id][$key] ?? null, 'after' => $after];
            }
            $rows[] = ['id' => $article->id, 'code' => $article->code, 'name' => $article->name, 'fields' => $fields];
        }

        return $rows;
    }
}
