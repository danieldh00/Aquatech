<?php

namespace App\Domains\Backups\Http;

use App\Domains\Backups\BackupHost;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The back-up schedule: weekday and time of the full backup, time of the daily incremental one, chains kept and the
 * restore test (on/off, weekday, time). Days 0 = Sunday; times Europe/Amsterdam. Keeping fewer chains than now asks the
 * own password again (TAK-0192, S-03).
 *
 * @phpstan-import-type Schedule from BackupHost
 */
final class ScheduleRequest extends FormRequest
{
    use ChecksPassword;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        $clock = 'regex:'.BackupHost::CLOCK;

        return [
            'fullDay' => ['required', 'integer', 'between:0,6'],
            'fullTime' => ['required', 'string', $clock],
            'incrementalTime' => ['required', 'string', $clock],
            'keepChains' => ['required', 'integer', 'between:1,12'],
            'testEnabled' => ['required', 'boolean'],
            'testDay' => ['required', 'integer', 'between:0,6'],
            'testTime' => ['required', 'string', $clock],
            'password' => ['sometimes', 'nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && $this->integer('keepChains') < app(BackupHost::class)->schedule()['keepChains']) {
                $this->checkPassword($validator);
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'fullDay' => 'dag volledige back-up', 'fullTime' => 'tijd volledige back-up', 'incrementalTime' => 'tijd dagelijkse back-up',
            'keepChains' => 'aantal weken bewaren', 'testEnabled' => 'hersteltest aan/uit', 'testDay' => 'dag hersteltest', 'testTime' => 'tijd hersteltest',
        ];
    }

    /**
     * @return Schedule
     */
    public function schedule(): array
    {
        return [
            'fullDay' => $this->integer('fullDay'),
            'fullTime' => $this->string('fullTime')->toString(),
            'incrementalTime' => $this->string('incrementalTime')->toString(),
            'keepChains' => $this->integer('keepChains'),
            'testEnabled' => $this->boolean('testEnabled'),
            'testDay' => $this->integer('testDay'),
            'testTime' => $this->string('testTime')->toString(),
        ];
    }
}
