<?php

namespace App\Domains\Website\Builder\Http;

use Illuminate\Foundation\Http\FormRequest;

/** Publishing a page of the page builder, or going back to an earlier version. */
final class LayoutActionRequest extends FormRequest
{
    /** The version the editor started from, null when there was none. Left out: overwrite whatever is there. */
    public const array SEEN = ['seen' => ['sometimes', 'nullable', 'integer', 'min:0']];

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return self::SEEN;
    }

    public static function seenOf(FormRequest $request): int|false|null
    {
        if (! $request->has('seen')) {
            return false;
        }

        return $request->input('seen') === null ? null : $request->integer('seen');
    }
}
