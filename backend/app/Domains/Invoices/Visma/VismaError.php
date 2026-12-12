<?php

namespace App\Domains\Invoices\Visma;

use Illuminate\Http\JsonResponse;
use RuntimeException;
use Throwable;

/**
 * A failure of the Visma connection with a code for the screen, a readable Dutch message and the HTTP status of the
 * answer. The cause (status and short answer of Visma) stays out of the message.
 */
final class VismaError extends RuntimeException
{
    /** Codes of the controls (paused, part off, disconnecting): no failure of the invoice, never in its error or the log. */
    public const array CONTROL_CODES = ['paused', 'part_off', 'disconnecting'];

    /** Codes after which the rest of a round has the same problem: the round stops. */
    public const array STOP_CODES = ['not_connected', 'disconnecting', 'not_configured', 'reconnect', 'token_failed', 'unreachable', 'no_terms', 'forbidden'];

    public function __construct(public readonly string $reason, string $message, public readonly int $status = 502, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    /** The answer for the screen: the readable message and the code. */
    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), 'code' => $this->reason], $this->status);
    }
}
