<?php

namespace App\Domains\Logboek\Http;

use App\Domains\Logboek\AppLogEntry;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Eloquent\Builder as BuilderContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The filters of the Logboek screen and its Excel export: level, source, period (Amsterdam days) and search text. */
final class LogFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'level' => ['sometimes', 'nullable', Rule::in(AppLogEntry::LEVELS)],
            'source' => ['sometimes', 'nullable', Rule::in(AppLogEntry::SOURCES)],
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,200'],
        ];
    }

    /**
     * @return Builder<AppLogEntry>
     */
    public function logQuery(): Builder
    {
        $query = AppLogEntry::query()->orderByDesc('logged_at')->orderByDesc('id');
        if ($this->filled('level')) {
            $query->where('level', $this->string('level')->toString());
        }
        if ($this->filled('source')) {
            $query->where('source', $this->string('source')->toString());
        }
        if ($this->filled('from')) {
            $query->where('logged_at', '>=', CarbonImmutable::parse($this->string('from')->toString(), 'Europe/Amsterdam')->startOfDay()->utc());
        }
        if ($this->filled('to')) {
            $query->where('logged_at', '<', CarbonImmutable::parse($this->string('to')->toString(), 'Europe/Amsterdam')->addDay()->startOfDay()->utc());
        }
        $term = trim($this->string('q')->toString());
        if ($term !== '') {
            $like = '%'.addcslashes($term, '%_\\').'%';
            $query->where(static function (BuilderContract $inner) use ($term, $like): void {
                $inner->where('error_id', $term)->orWhere('request_id', $term)->orWhere('message', 'ilike', $like);
            });
        }

        return $query;
    }
}
