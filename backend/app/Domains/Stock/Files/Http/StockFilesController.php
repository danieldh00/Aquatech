<?php

namespace App\Domains\Stock\Files\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Stock\Files\StockFile;
use App\Domains\Stock\Files\StockFileOwner;
use App\Domains\Stock\Files\StockFiles;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Files with a receipt, purchase order or freight invoice (Melding: TAK-0677): list, add, download and delete. They show
 * purchase prices, so every route needs `gegevens.inkoopprijzen`. A file is only ever sent as a download.
 */
final class StockFilesController
{
    public function __construct(private readonly StockFiles $files) {}

    public function index(string $owner, string $id): JsonResponse
    {
        return $this->listed($this->owner($owner, $id));
    }

    public function store(StoreStockFileRequest $request, string $owner, string $id, AuditLog $audit): JsonResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $found = $this->owner($owner, $id);
        $block = $request->string('block')->toString();
        $kind = $request->string('kind')->toString();
        $added = $this->files->add($found, $block, $kind, $request->originalName(), $request->bytes(), $actor);
        if ($added) {
            $audit->record('stock.file_stored', $actor->id, ['owner' => $found->column, 'id' => $found->id, 'block' => $block, 'kind' => $kind]);
        }

        return $this->listed($found, $added ? 201 : 200);
    }

    public function show(string $file): Response
    {
        $found = StockFile::query()->select(['id', 'name', 'mime', 'data'])->findOrFail($file);

        return new Response(Crypt::decryptString($found->data), 200, [
            'Content-Type' => $found->mime,
            'Content-Disposition' => HeaderUtils::makeDisposition('attachment', $found->name, str_replace('%', '', Str::ascii($found->name))),
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function destroy(Request $request, string $file, AuditLog $audit): JsonResponse
    {
        $found = StockFile::query()->select(StockFile::COLUMNS)->findOrFail($file);
        $found->delete();
        $audit->record('stock.file_deleted', $request->user()?->id, [
            'id' => $found->batch ?? $found->movement_id ?? $found->order_id ?? $found->freight_invoice_id, 'block' => $found->block, 'kind' => $found->kind,
        ]);

        return new JsonResponse(null, 204);
    }

    private function owner(string $type, string $id): StockFileOwner
    {
        return $this->files->owner($type, $id) ?? throw new NotFoundHttpException('Ontvangst niet gevonden.');
    }

    private function listed(StockFileOwner $owner, int $status = 200): JsonResponse
    {
        return new JsonResponse(['data' => $this->files->list($owner)], $status);
    }
}
