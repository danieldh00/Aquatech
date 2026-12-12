<?php

namespace App\Domains\Webshop\Http\Returns;

use App\Domains\Webshop\Returns\ReturnData;
use App\Domains\Webshop\Returns\Returns;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Staff approve (all, or pieces per line) or refuse a return. A refusal or a partial approval needs a note.
 */
final class DecideReturnController
{
    public function __invoke(Request $request, string $return, Returns $returns): JsonResponse
    {
        $input = $request->validate([
            'approve' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:1000'],
            'lines' => ['nullable', 'array', 'max:200'],
            'lines.*.line_id' => ['required', 'uuid', 'distinct'],
            'lines.*.qty' => ['required', 'integer', 'min:0', 'max:9999'],
        ]);
        $approved = null;
        if (is_array($input['lines'] ?? null)) {
            $approved = [];
            foreach ($input['lines'] as $line) {
                if (is_array($line) && is_string($line['line_id'] ?? null) && is_int($line['qty'] ?? null)) {
                    $approved[strtolower($line['line_id'])] = $line['qty'];
                }
            }
        }
        /** @var User $actor */
        $actor = $request->user();
        $decided = $returns->decide($return, $request->boolean('approve'), $request->string('note')->toString(), $approved, $actor);

        return new JsonResponse(['return' => ReturnData::of($decided)]);
    }
}
