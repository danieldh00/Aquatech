<?php

namespace App\Domains\Purchasing\Http;

use App\Domains\Purchasing\Mail\PurchaseOrderMailer;
use App\Domains\Purchasing\PurchaseOrder;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /api/purchasing/orders/{order}/send {to?, subject?, text?, resend?}: mails the order with its PDF to the
 * supplier. A concept for a customer order is ordered in the same step ("Goedkeuren en versturen", Melding: TAK-0022).
 */
final class SendOrderController
{
    public function __invoke(Request $request, PurchaseOrder $order, PurchaseOrderMailer $mailer, OrderData $data): JsonResponse
    {
        $request->validate([
            'to' => ['nullable', 'string', 'max:800'],
            'subject' => ['nullable', 'string', 'max:'.PurchaseOrderMailer::MAX_SUBJECT],
            'text' => ['nullable', 'string', 'max:'.PurchaseOrderMailer::MAX_TEXT],
            'resend' => ['nullable', 'boolean'],
        ]);
        /** @var User $actor */
        $actor = $request->user();
        $to = $request->filled('to') ? $request->string('to')->toString() : null;
        $subject = $request->filled('subject') ? $request->string('subject')->toString() : null;
        $text = $request->filled('text') ? $request->string('text')->toString() : null;
        $order = $mailer->send($order, $to, $subject, $text, $request->boolean('resend'), $actor->id);

        return new JsonResponse($data->detail($order));
    }
}
