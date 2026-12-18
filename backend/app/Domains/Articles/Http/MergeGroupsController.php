<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\SubItems\SubItemLinks;
use App\Domains\Audit\AuditLog;
use App\Domains\Webshop\Redirects\ShopRedirects;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Merges article groups (main products) into one (Melding: TAK-0194): all sub-articles hang under the group that stays,
 * the other groups are archived and their webshop page redirects to the one that stays. Id, code, stock, prices and
 * history of the sub-articles stay as they are.
 */
final class MergeGroupsController
{
    public function __invoke(MergeGroupsRequest $request, SubItemLinks $links, ShopRedirects $redirects, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $keep = $request->keep();
        $others = $request->others();
        $moved = count(array_filter($request->orderedSubs(), static fn (Article $sub): bool => $sub->group_id !== $keep->id));
        // The shop addresses are read before the groups are archived: an archived group is not in the catalogue anymore.
        $keepSlug = $redirects->productSlug($keep->id);
        $oldSlugs = [];
        foreach ($others as $other) {
            $oldSlugs[$other->id] = $redirects->productSlug($other->id);
        }

        DB::transaction(function () use ($links, $keep, $others, $request, $redirects, $keepSlug, $oldSlugs): void {
            $links->mergeGroups($keep, $others, $request->orderedSubs(), $request->values());
            foreach ($others as $other) {
                $old = $oldSlugs[$other->id];
                if ($keepSlug !== null && $old !== null) {
                    $redirects->add(ShopRedirects::PRODUCT, $old, ShopRedirects::PRODUCT, $keepSlug);
                }
            }
        });

        $codes = array_map(static fn (Article $other): string => $other->code, $others);
        $audit->record('articles.groups_merged', $actor->id, ['group' => $keep->code, 'archived' => implode(', ', $codes), 'sub_items' => count($request->subIds())]);

        return new JsonResponse(['id' => $keep->id, 'code' => $keep->code, 'moved' => $moved, 'archived' => $codes]);
    }
}
