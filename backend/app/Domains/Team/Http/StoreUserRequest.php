<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\Rights;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Input for a new staff account. No password: the user chooses one with the link from the invitation.
 */
final class StoreUserRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (is_string($email)) {
            $this->merge(['email' => Str::lower(trim($email))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // The address is the sign-in name, so it is unique over all accounts.
            'email' => ['required', 'string', 'email:rfc', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['nullable', 'string', 'max:40'],
            // Only staff roles of this organisation; customer accounts come with the Klanten domain.
            'role' => ['required', 'string', Rule::exists('roles', 'key')->where('tenant_id', app(Tenancy::class)->id())->where('kind', Rights::KIND_STAFF)],
        ];
    }

    public function name(): string
    {
        return $this->string('name')->trim()->toString();
    }

    public function email(): string
    {
        return $this->string('email')->toString();
    }

    public function phone(): ?string
    {
        $phone = $this->string('phone')->trim()->toString();

        return $phone === '' ? null : $phone;
    }

    public function roleKey(): string
    {
        return $this->string('role')->toString();
    }
}
