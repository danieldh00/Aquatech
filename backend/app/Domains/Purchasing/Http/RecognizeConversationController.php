<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\ConversationRecognizer;
use App\Domains\Purchasing\PurchasingText;
use App\Domains\Suppliers\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * POST /api/purchasing/conversations/recognize {text, supplier_id?}: the suppliers a shared or pasted conversation
 * points at, with their open orders (Melding: TAK-0036). With supplier_id the user picked the supplier by hand; it
 * then comes first. Writes nothing.
 */
final class RecognizeConversationController
{
    public function __invoke(Request $request, ConversationRecognizer $recognizer): JsonResponse
    {
        $request->validate([
            'text' => ['nullable', 'string', 'max:5000'],
            'supplier_id' => ['nullable', 'uuid'],
        ]);
        $chosen = null;
        $supplierId = $request->string('supplier_id')->toString();
        if ($supplierId !== '') {
            $chosen = Supplier::query()->whereNull('archived_at')->find($supplierId, ['id', 'name']);
            if (! $chosen instanceof Supplier) {
                throw ValidationException::withMessages(['supplier_id' => PurchasingText::get('timeline.unknown_supplier')]);
            }
        }

        $text = $request->string('text')->toString();
        if ($chosen === null && trim($text) === '') {
            return new JsonResponse(['suppliers' => []]);
        }

        return new JsonResponse(['suppliers' => $recognizer->recognize($text, $chosen)]);
    }
}
