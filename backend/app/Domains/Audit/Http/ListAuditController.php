<?php

namespace App\Domains\Audit\Http;

use App\Domains\Audit\AuditEntry;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/admin/audit: a page of the audit log of the organisation, newest first, optionally filtered on a part of the
 * event name (`q`). Secrets never reach the log, so the context is shown as it is stored.
 */
final class ListAuditController
{
    public function __invoke(Request $request): JsonResponse
    {
        $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:80'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $perPage = $request->integer('per_page', 50);
        $term = trim($request->string('q')->toString());
        $query = AuditEntry::query()->orderByDesc('occurred_at')->orderByDesc('id');
        if ($term !== '') {
            $query->where('event', 'ilike', '%'.addcslashes($term, '%_\\').'%');
        }
        $page = $query->paginate($perPage, ['id', 'event', 'user_id', 'ip_address', 'context', 'occurred_at']);
        $ids = $page->getCollection()->pluck('user_id')->filter()->unique()->values()->all();
        /** @var array<string, string> $names */
        $names = $ids === [] ? [] : User::query()->whereIn('id', $ids)->pluck('name', 'id')->all();

        return new JsonResponse([
            'data' => $page->getCollection()->map(static fn (AuditEntry $entry): array => [
                'id' => $entry->id,
                'event' => $entry->event,
                'user' => $entry->user_id === null ? null : ($names[$entry->user_id] ?? null),
                'ip_address' => $entry->ip_address,
                'context' => $entry->context,
                'occurred_at' => $entry->occurred_at->toIso8601String(),
            ])->all(),
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => $perPage,
        ], 200, ['Cache-Control' => 'no-store']);
    }
}
