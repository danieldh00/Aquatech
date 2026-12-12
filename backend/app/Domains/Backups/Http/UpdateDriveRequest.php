<?php

namespace App\Domains\Backups\Http;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The settings of the Google Drive copy. The client secret is optional: empty keeps the stored one.
 */
final class UpdateDriveRequest extends FormRequest
{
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
        ];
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
