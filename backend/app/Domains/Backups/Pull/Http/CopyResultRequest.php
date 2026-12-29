<?php

namespace App\Domains\Backups\Pull\Http;

use App\Domains\Backups\RemoteCopy;
use Illuminate\Foundation\Http\FormRequest;

/** POST /api/backups/copy-result: one round of servertaak 0026, with what is kept at home now. */
final class CopyResultRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $count = ['required', 'integer', 'min:0', 'max:1000000000'];

        return [
            'state' => ['required', 'string', 'in:'.implode(',', RemoteCopy::STATES)],
            'message' => ['nullable', 'string', 'max:400'],
            'newest_dump' => ['nullable', 'string', 'regex:/^[A-Za-z0-9.-]{1,80}$/'],
            'newest_base' => ['nullable', 'string', 'regex:/^[A-Za-z0-9.-]{1,80}$/'],
            'dumps' => $count,
            'bases' => $count,
            'wal' => $count,
            'used_mb' => $count,
            'free_mb' => $count,
        ];
    }
}
