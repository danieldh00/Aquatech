<?php

namespace App\Domains\Planner\Recognition;

use RuntimeException;

/**
 * Reading a plan with the AI failed in a way the user should hear about: a code for the planner, a readable Dutch
 * message (never the key or the image) and the HTTP status of the answer.
 */
final class RecognitionFailed extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $status = 502)
    {
        parent::__construct($message);
    }

    /** Whether the AI did read the image (and the organisation pays for it): a refusal, a cut-off or unreadable answer. */
    public function billed(): bool
    {
        return in_array($this->errorCode, ['refusal', 'too_long', 'invalid_output'], true);
    }
}
