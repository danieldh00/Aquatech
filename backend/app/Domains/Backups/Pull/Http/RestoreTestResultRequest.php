<?php

namespace App\Domains\Backups\Pull\Http;

use App\Domains\Backups\RestoreTest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * POST /api/backups/restore-test-result: one run of the restore test on the Proxmox, in the form servertaak 0007
 * writes to hersteltest.json. The shape is checked here; every field is cleaned again by RestoreTest::clean.
 */
final class RestoreTestResultRequest extends FormRequest
{
    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $stamp = 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/';

        return [
            'state' => ['required', 'string', 'in:'.implode(',', RestoreTest::STATES)],
            'trigger' => ['nullable', 'string', 'in:gepland,handmatig'],
            'kind' => ['required', 'string', 'in:dump,keten'],
            'started_at' => ['required', 'string', $stamp],
            'finished_at' => ['nullable', 'string', $stamp],
            'backup_name' => ['nullable', 'string', 'max:120'],
            'backup_at' => ['nullable', 'string', $stamp],
            'message' => ['nullable', 'string', 'max:400'],
            'total_seconds' => ['nullable', 'integer', 'min:0'],
            'steps' => ['nullable', 'array', 'max:30'],
            'steps.*.name' => ['required', 'string', 'max:40'],
            'steps.*.seconds' => ['required', 'integer', 'min:0'],
            'steps.*.ok' => ['required', 'boolean'],
            'checks' => ['nullable', 'array', 'max:30'],
            'checks.*.name' => ['required', 'string', 'max:120'],
            'checks.*.ok' => ['required', 'boolean'],
            'tables.backup' => ['nullable', 'integer', 'min:0'],
            'tables.production' => ['nullable', 'integer', 'min:0'],
            'migrations.backup' => ['nullable', 'integer', 'min:0'],
            'migrations.production' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
