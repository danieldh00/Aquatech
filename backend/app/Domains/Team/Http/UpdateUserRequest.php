<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\Rights;
use App\Support\Tenancy\Tenancy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Input for changing a staff account: name, phone, role and rights of this person. The e-mail address is the sign-in name and stays.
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
            // Everything this person may do. Left out: the differences from the role stay as they are.
            'rights' => ['sometimes', 'array', 'max:150'],
            'rights.*' => ['string', 'distinct'],
            'role' => ['required', 'string', Rule::exists('roles', 'key')->where('tenant_id', app(Tenancy::class)->id())->where('kind', Rights::KIND_STAFF)],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $problem = $validator->errors()->isEmpty() ? RoleRightsRule::problem($this->rights() ?? [], Rights::KIND_STAFF) : null;
                if ($problem !== null) {
                    $validator->errors()->add('rights', $problem);
                }
            },
        ];
    }

    /**
     * @return list<string>|null
     */
    public function rights(): ?array
    {
        return $this->has('rights') ? array_values(array_filter($this->array('rights'), is_string(...))) : null;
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
