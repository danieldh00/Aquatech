<?php

namespace App\Domains\Articles\Specifications\Http;

use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Specifications\SpecRangeMerge;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * POST /api/articles/spec-attributes/merge-range: shows what joining a minimum and a maximum gives, and does it when the
 * admin confirms that preview (Melding: TAK-0640).
 *
 * @phpstan-import-type Plan from SpecRangeMerge
 */
final class MergeSpecRangeController
{
    /** The rows to look at go first; the counts are complete. */
    private const int MAX_ROWS = 1000;

    public function __invoke(MergeSpecRangeRequest $request, SpecRangeMerge $merge, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        [$low, $high, $name] = [$request->low(), $request->high(), $request->name()];
        if ($request->fingerprint() === '') {
            return new JsonResponse(['merged' => false, ...self::response($merge->plan($low, $high, $name))]);
        }
        $done = $merge->apply($low, $high, $name, $request->fingerprint());
        if ($done === null) {
            return new JsonResponse(['code' => 'changed', 'message' => ArticleText::get('spec_merge_changed')], 409);
        }
        $audit->record('articles.spec_attributes_merged', $actor->id, ['low' => $low->name, 'high' => $high->name, 'attribute' => $done['attribute']->id, 'name' => $name, 'rows' => count($done['plan']['rows'])]);

        return new JsonResponse(['merged' => true, ...self::response($done['plan'])]);
    }

    /**
     * @param  Plan  $plan
     * @return array<string, mixed>
     */
    private static function response(array $plan): array
    {
        $order = [SpecRangeMerge::WRONG => 0, SpecRangeMerge::INCOMPLETE => 1, '' => 2];
        $rows = $plan['rows'];
        usort($rows, static fn (array $left, array $right): int => ($order[$left['problem']] ?? 2) <=> ($order[$right['problem']] ?? 2));

        return [
            'rows' => array_map(static fn (array $row): array => array_diff_key($row, ['values' => true]), array_slice($rows, 0, self::MAX_ROWS)),
            'complete' => $plan['complete'], 'incomplete' => $plan['incomplete'], 'wrong' => $plan['wrong'], 'fingerprint' => $plan['fingerprint'],
        ];
    }
}
