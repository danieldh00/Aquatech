<?php

namespace App\Domains\Monitoring\Health\Http;

use App\Domains\Monitoring\Health\HealthLog;
use App\Domains\Monitoring\Health\HealthLogEntry;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Query of GET /health/logs, contract v1 (Melding: TAK-0314). The cursor is opaque to the caller: at most 200
 * printable ASCII characters without spaces; this app only ever hands out digits.
 */
final class ListHealthLogsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'min_level' => ['sometimes', 'string', Rule::in(HealthLogEntry::LEVELS)],
            'cursor' => ['sometimes', 'string', 'max:200', 'regex:/^[\x21-\x7E]+$/', 'regex:/^\d{1,18}$/'],
            'since_time' => ['sometimes', 'string', 'date'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.HealthLog::MAX_LIMIT],
        ];
    }

    public function minLevel(): string
    {
        $level = $this->validated('min_level');

        return is_string($level) ? $level : 'critical';
    }

    public function cursor(): ?string
    {
        $cursor = $this->validated('cursor');

        return is_string($cursor) ? $cursor : null;
    }

    public function since(): ?CarbonImmutable
    {
        $since = $this->validated('since_time');

        return is_string($since) ? CarbonImmutable::parse($since) : null;
    }

    public function limit(): int
    {
        $limit = $this->validated('limit');

        return is_numeric($limit) ? (int) $limit : HealthLog::MAX_LIMIT;
    }
}
