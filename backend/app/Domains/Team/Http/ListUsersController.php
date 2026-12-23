<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\Rights;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * The staff accounts, searched, filtered and paged on the server. Customer accounts are not part of the team.
 */
final class ListUsersController
{
    public function __invoke(ListUsersRequest $request): JsonResponse
    {
        $query = User::query()
            ->select(['id', 'name', 'email', 'phone', 'role_id', 'right_changes', 'disabled_at', 'must_change_password', 'two_factor_confirmed_at'])
            ->with('role')
            ->where(fn (Builder $staff) => $staff
                ->whereNull('role_id')
                ->orWhereHas('role', fn (Builder $role) => $role->where('kind', Rights::KIND_STAFF)));

        $search = $request->search();
        if ($search !== '') {
            $pattern = '%'.addcslashes($search, '%_\\').'%';
            $query->where(fn (Builder $match) => $match->whereLike('name', $pattern)->orWhereLike('email', $pattern));
        }
        if ($request->roleKey() !== '') {
            $query->whereHas('role', fn (Builder $role) => $role->where('key', $request->roleKey()));
        }
        if ($request->status() === ListUsersRequest::ACTIVE) {
            $query->whereNull('disabled_at');
        } elseif ($request->status() === ListUsersRequest::DISABLED) {
            $query->whereNotNull('disabled_at');
        }

        $page = $query->orderBy('name')->orderBy('id')
            ->paginate(perPage: $request->perPage(), page: $request->pageNumber());

        $data = [];
        foreach ($page->items() as $user) {
            $data[] = TeamUserData::from($user);
        }

        return new JsonResponse([
            'data' => $data,
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'per_page' => $page->perPage(),
        ]);
    }
}
