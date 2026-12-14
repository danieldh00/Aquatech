<?php

namespace App\Domains\Purchasing\Documents;

use App\Domains\Planner\Recognition\AiDailyQuota;
use App\Domains\Settings\AiModels;
use App\Domains\Settings\AiUsageRecorder;
use App\Domains\Settings\Settings;

/**
 * Reads a supplier PDF with the AI of the organisation (TAK-0021): checks that AI is on and set up, takes one request
 * from the daily AI ceiling and gives the request back when the service itself failed. Shared by reading a document for
 * a new receipt and reading an invoice on an existing receipt.
 */
final class SupplierDocumentReading
{
    public function __construct(private readonly Settings $settings, private readonly AiDailyQuota $quota, private readonly OrderDocumentReader $reader, private readonly AiUsageRecorder $usage) {}

    /**
     * @return array{answer: array<mixed>, model: string, usage?: array{input: int, output: int, cache_read: int, cache_write: int}}
     *
     * @throws OrderDocumentFailed when the file is no PDF, AI is off or not set up, the ceiling is reached or reading failed
     */
    public function read(string $bytes): array
    {
        if (! str_starts_with($bytes, '%PDF-')) {
            throw new OrderDocumentFailed('invalid_file', 'Alleen een PDF-bestand kan worden ingelezen.', 422);
        }
        if (! $this->settings->bool('aiEnabled')) {
            throw new OrderDocumentFailed('disabled', 'Inlezen met AI staat uit (Beheer > Koppelingen > AI-sleutel). Vul de regels met de hand in.', 409);
        }
        $apiKey = $this->settings->string('anthropicApiKey');
        if ($apiKey === '') {
            throw new OrderDocumentFailed('not_configured', 'Inlezen is niet ingesteld: een beheerder kan de API-sleutel invullen bij Beheer > Koppelingen > AI-sleutel.', 409);
        }
        $model = $this->settings->string('aiModel');
        $model = array_key_exists($model, AiModels::SELECTABLE) ? $model : AiModels::DEFAULT;
        if (! $this->quota->take()) {
            throw new OrderDocumentFailed('daily_limit', 'Het dagelijkse maximum voor AI-verzoeken is bereikt. Probeer het morgen opnieuw of vul de regels met de hand in.', 429);
        }
        try {
            $read = $this->reader->read($apiKey, $model, base64_encode($bytes));
            $this->usage->record('inkoop_inlezen', $read['model'], $read['usage'] ?? [], auth()->id() === null ? null : (string) auth()->id());

            return $read;
        } catch (OrderDocumentFailed $error) {
            if (in_array($error->errorCode, ['auth', 'no_credit', 'rate_limited', 'api_error'], true)) {
                $this->quota->release();
            }
            throw $error;
        }
    }
}
