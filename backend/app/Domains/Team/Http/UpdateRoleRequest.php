<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\Role;
use App\Domains\Team\TeamText;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Input for changing a role: name, description and rights. Key and kind never change.
 */
final class UpdateRoleRequest extends FormRequest
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:300'],
            'rights' => ['present', 'array', 'max:150'],
            'rights.*' => ['string', 'distinct'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $role = $this->role();
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                // The fixed role keeps the organisation manageable: nothing about it can change.
                if ($role->locked) {
                    $validator->errors()->add('rights', TeamText::get('role_locked'));

                    return;
                }
                $problem = RoleRightsRule::problem($this->rights(), $role->kind);
                if ($problem !== null) {
                    $validator->errors()->add('rights', $problem);
                }
                if (Role::query()->where('id', '!=', $role->id)->whereRaw('lower(name) = ?', [Str::lower($this->name())])->exists()) {
                    $validator->errors()->add('name', TeamText::get('role_name_taken'));
                }
            },
        ];
    }

    public function role(): Role
    {
        $role = $this->route('role');
        abort_unless($role instanceof Role, 404);

        return $role;
    }

    public function name(): string
    {
        return $this->string('name')->trim()->toString();
    }

    public function description(): ?string
    {
        $description = $this->string('description')->trim()->toString();

        return $description === '' ? null : $description;
    }

    /**
     * @return list<string>
     */
    public function rights(): array
    {
        return array_values(array_filter($this->array('rights'), is_string(...)));
    }
}
