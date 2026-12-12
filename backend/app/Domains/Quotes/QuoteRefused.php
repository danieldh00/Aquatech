<?php

namespace App\Domains\Quotes;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * An action on a quote that is not allowed in its state (409) or with this input (422 with a field). Carries a Dutch
 * message for the screen and a code (`locked`, `changed`, ...) the screen can act on.
 */
final class QuoteRefused extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 409, public readonly ?string $reason = null, public readonly ?string $field = null)
    {
        parent::__construct($message);
    }

    /**
     * @param  array<string, string|int>  $values
     */
    public static function text(string $key, array $values = [], int $status = 409, ?string $reason = null, ?string $field = null): self
    {
        return new self(QuoteText::get($key, $values), $status, $reason ?? $key, $field);
    }

    public function render(): JsonResponse
    {
        $body = ['message' => $this->getMessage()];
        if ($this->reason !== null) {
            $body['code'] = $this->reason;
        }
        if ($this->field !== null) {
            $body['errors'] = [$this->field => [$this->getMessage()]];
        }

        return new JsonResponse($body, $this->status);
    }
}
