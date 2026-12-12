<?php

namespace App\Domains\Articles\Http;

use App\Domains\Articles\CodeRegistry;
use App\Domains\Articles\Kind;
use Illuminate\Http\JsonResponse;

/**
 * The code a new article of a kind would get, and whether it is free. A problem with the input (unreadable thread,
 * no diameter) comes back as `error`, not as 422: the form shows it next to the proposal while typing.
 */
final class CodeProposalController
{
    public function __invoke(CodeProposalRequest $request): JsonResponse
    {
        $kind = Kind::query()->with('brand')->findOrFail($request->string('sub_group_id')->toString());
        $result = CodeRegistry::forKind($kind, $request->string('diameter')->toString(), $request->string('thread')->toString(), $request->boolean('is_group'));

        return new JsonResponse([
            'code' => $result['code'] ?? null,
            'taken' => $result['taken'] ?? false,
            'error' => $result['error'] ?? null,
        ]);
    }
}
