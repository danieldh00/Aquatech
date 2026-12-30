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
        // Fingerprints only (12 characters of a hash), never a key; missing from an older script.
        $fingerprint = ['nullable', 'string', 'regex:/^[0-9a-f]{12}$/D'];
        $count = ['required', 'integer:strict', 'min:0', 'max:1000000000'];

        return [
            'state' => ['required', 'string', 'in:'.implode(',', RemoteCopy::STATES)],
            'message' => ['required_if:state,fout', 'nullable', 'string', 'max:400'],
            'newest_dump' => ['nullable', 'string', 'regex:/^[A-Za-z0-9.-]{1,80}$/'],
            'newest_base' => ['nullable', 'string', 'regex:/^[A-Za-z0-9.-]{1,80}$/'],
            'dumps' => $count,
            'bases' => $count,
            'wal' => $count,
            'used_mb' => $count,
            'free_mb' => $count,
            'master_key' => $fingerprint,
            'app_key' => $fingerprint,
        ];
    }
}
