<?php

namespace App\Domains\Mcp\Http;

use App\Domains\Mcp\Tools\ToolRegistry;
use Illuminate\Http\JsonResponse;

/** GET /api/admin/ai-connector/tools: which tools the AI connection offers and what each one needs (Beheer). */
final class ToolCatalogueController
{
    public function __invoke(ToolRegistry $tools): JsonResponse
    {
        return new JsonResponse(['tools' => $tools->catalogue()], 200, ['Cache-Control' => 'no-store']);
    }
}
