<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\Rights;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Input for changing a staff account: name, phone and role. The e-mail address is the sign-in name and stays.
 */
final class UpdateUserRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'role' => ['required', 'string', Rule::exists('roles', 'key')->where('tenant_id', app(Tenancy::class)->id())->where('kind', Rights::KIND_STAFF)],
        ];
    }

    public function name(): string
    {
        return $this->string('name')->trim()->toString();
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
