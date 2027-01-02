<?php

namespace App\Domains\Website\Images;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** An image the website cannot use, with the reason for the user. */
final class ImageRefused extends RuntimeException
{
    private function __construct(private readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    public static function because(string $reason, string $message): self
    {
        return new self($reason, $message);
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['code' => $this->reason, 'message' => $this->getMessage()], 422);
    }

    public function report(): bool
    {
        return true;
    }
}
