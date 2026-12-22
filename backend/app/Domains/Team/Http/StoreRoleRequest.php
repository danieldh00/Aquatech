<?php

namespace App\Domains\Team\Http;

use App\Domains\Team\Rights;
use App\Domains\Team\Role;
use App\Domains\Team\TeamText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Input for a new own role. The key is derived from the name; the rights must fit the kind of role.
 */
final class StoreRoleRequest extends FormRequest
{
    /** Same shape as in the old application: starts with a letter, 2 to 30 characters. */
    private const string KEY_PATTERN = '/^[a-z][a-z0-9-]{1,29}$/';

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:300'],
            'kind' => ['required', 'string', Rule::in(array_keys(Rights::KINDS))],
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
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }
                $problem = RoleRightsRule::problem($this->rights(), $this->kind());
                if ($problem !== null) {
                    $validator->errors()->add('rights', $problem);
                }
                if (preg_match(self::KEY_PATTERN, $this->key()) !== 1) {
                    $validator->errors()->add('name', TeamText::get('role_name_invalid'));
                } elseif ($this->nameIsTaken()) {
                    $validator->errors()->add('name', TeamText::get('role_name_taken'));
                }
            },
        ];
    }

    private function nameIsTaken(): bool
    {
        return Role::query()
            ->where(fn (Builder $query) => $query->where('key', $this->key())->orWhereRaw('lower(name) = ?', [Str::lower($this->name())]))
            ->exists();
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

    public function kind(): string
    {
        return $this->string('kind')->toString();
    }

    /**
     * @return list<string>
     */
    public function rights(): array
    {
        return array_values(array_filter($this->array('rights'), is_string(...)));
    }

    /**
     * "Werkvoorbereider Noord" becomes "werkvoorbereider-noord": no accents, starts with a letter, at most 30 characters.
     */
    public function key(): string
    {
        $slug = ltrim(Str::slug($this->name()), '0123456789-');

        return rtrim(Str::substr($slug, 0, 30), '-');
    }
}
