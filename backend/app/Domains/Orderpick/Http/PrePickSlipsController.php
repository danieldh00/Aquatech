<?php

namespace App\Domains\Orderpick\Http;

use App\Domains\Audit\AuditLog;
use App\Domains\Orderpick\Picking;
use App\Domains\Orderpick\PrePickSlips;
use App\Domains\Settings\DocumentFrames;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * POST /api/orderpick/packing-slips {ids}: the packing slips of the chosen orders in one PDF, to print before picking
 * (Te picken), at most 100 orders. All or nothing: an order that cannot be picked refuses the whole set (409
 * `slips_refused`). Remembers when the slips were printed.
 */
final class PrePickSlipsController
{
    public const int MAX_ORDERS = 100;

    public function __invoke(Request $request, Picking $picking, DocumentFrames $frames, AuditLog $audit): Response
    {
        /** @var array{ids: list<string>} $data */
        $data = $request->validate(['ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_ORDERS], 'ids.*' => ['required', 'uuid']]);
        $ids = array_values(array_unique(array_map(strtolower(...), $data['ids'])));
        $entries = $picking->slipEntries($ids);
        $pdf = PrePickSlips::make($frames->make('Pakbonnen'), $entries);
        $picking->slipsPrinted($ids);
        /** @var User $actor */
        $actor = $request->user();
        $audit->record('orderpick.packing_slips', $actor->id, ['orders' => count($entries)]);

        return PdfResponse::make($pdf, count($entries) === 1 ? 'Pakbon '.$entries[0]['order']->number.'.pdf' : 'Pakbonnen.pdf');
    }
}
