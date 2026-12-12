<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\Article;
use App\Domains\Articles\ArticleText;
use App\Domains\Articles\Unit;
use App\Domains\Audit\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Removes a unit that no article uses.
 */
final class DeleteUnitController
{
    public function __invoke(Request $request, Unit $unit, AuditLog $audit): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        if (Article::query()->whereRaw('lower(unit) = ?', [Str::lower($unit->name)])->exists()) {
            throw ValidationException::withMessages(['unit' => [ArticleText::get('unit_in_use', ['name' => $unit->name])]]);
        }
        $unit->delete();
        $audit->record('articles.unit_deleted', $actor->id, ['unit' => $unit->name]);

        return new Response(status: 204);
    }
}
