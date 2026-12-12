<?php

namespace App\Domains\Monitoring\Http;

use App\Domains\Monitoring\MonitoringHosts;
use App\Domains\Monitoring\MonitoringSettings;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The settings of the monitoring. Webhook and heartbeat only to an https address on a host of the allowlist
 * (MonitoringHosts); empty = none.
 */
final class UpdateMonitoringRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $thresholds = [];
        foreach (MonitoringSettings::THRESHOLDS as $key => [, $min, $max]) {
            $thresholds["thresholds.{$key}"] = ['required', 'integer', "between:{$min},{$max}"];
        }

        return [
            'enabled' => ['required', 'boolean'],
            'recipients' => ['present', 'array', 'max:'.MonitoringSettings::MAX_RECIPIENTS],
            'recipients.*' => ['string', 'email:rfc', 'max:200'],
            'webhook_url' => ['present', 'nullable', 'string', 'max:500', self::allowedHost(MonitoringHosts::WEBHOOK)],
            'heartbeat_url' => ['present', 'nullable', 'string', 'max:500', self::allowedHost(MonitoringHosts::HEARTBEAT)],
            'notify_recovery' => ['required', 'boolean'],
            'reminder_hours' => ['required', 'integer', 'between:0,168'],
            'muted' => ['present', 'array', 'max:'.MonitoringSettings::MAX_MUTED],
            'muted.*' => ['string', 'regex:'.MonitoringSettings::CHECK_KEY],
            'thresholds' => ['required', 'array'],
            ...$thresholds,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'recipients' => 'ontvangers', 'recipients.*' => 'e-mailadres', 'webhook_url' => 'webhook', 'heartbeat_url' => 'heartbeat-adres',
            'reminder_hours' => 'herinnering', 'muted' => 'gedempte controles',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function config(): array
    {
        return [
            'enabled' => $this->boolean('enabled'),
            'recipients' => $this->input('recipients'),
            'webhook_url' => is_string($this->input('webhook_url')) ? trim($this->input('webhook_url')) : '',
            'heartbeat_url' => is_string($this->input('heartbeat_url')) ? trim($this->input('heartbeat_url')) : '',
            'notify_recovery' => $this->boolean('notify_recovery'),
            'reminder_hours' => $this->integer('reminder_hours'),
            'muted' => $this->input('muted'),
            'thresholds' => $this->input('thresholds'),
        ];
    }

    /**
     * @param  list<string>  $hosts
     */
    private static function allowedHost(array $hosts): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($hosts): void {
            if (is_string($value) && trim($value) !== '' && MonitoringHosts::clean($value, $hosts) === '') {
                $fail('Alleen een https-adres bij '.implode(' of ', $hosts).' (de app mag alleen naar toegestane adressen).');
            }
        };
    }
}
