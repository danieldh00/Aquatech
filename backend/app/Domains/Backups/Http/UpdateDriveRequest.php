<?php

namespace App\Domains\Backups\Http;

use App\Domains\Backups\DriveSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * The settings of the Google Drive copy. The client secret is optional: empty keeps the stored one. Weakening the copy
 * (switching it off or keeping fewer days, TAK-0192, S-03) or pointing it elsewhere while it is on (another client ID,
 * secret, redirect URI or folder; Melding: TAK-0309) asks the own password again. First-time setup (copy off) does not.
 */
final class UpdateDriveRequest extends FormRequest
{
    use ChecksPassword;

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'client_id' => ['present', 'nullable', 'string', 'max:200', 'regex:/^[\w.:@-]*$/'],
            'client_secret' => ['sometimes', 'nullable', 'string', 'min:8', 'max:300'],
            'redirect_uri' => ['present', 'nullable', 'string', 'max:300'],
            'folder_name' => ['present', 'nullable', 'string', 'max:100'],
            'keep_days' => ['required', 'integer', 'between:1,365'],
            'password' => ['sometimes', 'nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isEmpty() && ($this->weakens() || $this->redirects())) {
                $this->checkPassword($validator);
            }
        }];
    }

    /** Whether the copy gets less protection than it has now: switched off, or kept for fewer days. */
    private function weakens(): bool
    {
        $current = app(DriveSettings::class)->config();

        return $current['enabled'] && (! $this->boolean('enabled') || $this->integer('keep_days') < $current['keep_days']);
    }

    /**
     * Whether the copy, while on, would go to another Google app or folder: a different client ID, redirect URI or
     * folder (compared as stored, after cleaning), or a client secret that differs from the stored one.
     */
    private function redirects(): bool
    {
        $drive = app(DriveSettings::class);
        $current = $drive->config();
        if (! $current['enabled']) {
            return false;
        }
        $next = DriveSettings::cleanConfig($this->config());
        foreach (['client_id', 'redirect_uri', 'folder_name'] as $key) {
            if ($next[$key] !== $current[$key]) {
                return true;
            }
        }
        $secret = $this->clientSecret();

        return $secret !== null && ! hash_equals($drive->clientSecret(), $secret);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['client_id' => 'client ID', 'client_secret' => 'client secret', 'redirect_uri' => 'redirect URI', 'folder_name' => 'mapnaam', 'keep_days' => 'bewaartermijn'];
    }

    /**
     * @return array{enabled: bool, client_id: string, redirect_uri: string, folder_name: string, keep_days: int}
     */
    public function config(): array
    {
        $text = fn (string $key): string => is_string($this->input($key)) ? trim($this->input($key)) : '';

        return [
            'enabled' => $this->boolean('enabled'), 'client_id' => $text('client_id'), 'redirect_uri' => $text('redirect_uri'),
            'folder_name' => $text('folder_name'), 'keep_days' => $this->integer('keep_days'),
        ];
    }

    public function clientSecret(): ?string
    {
        $secret = $this->input('client_secret');

        return is_string($secret) && trim($secret) !== '' ? trim($secret) : null;
    }
}
