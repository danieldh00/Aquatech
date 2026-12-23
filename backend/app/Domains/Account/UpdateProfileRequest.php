<?php

namespace App\Domains\Account;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Input of "Mijn profiel". A different e-mail address (the sign-in name) needs the current password, as in the old app.
 */
final class UpdateProfileRequest extends FormRequest
{
    /** The address is saved in lower case, so the check on a taken address compares it that way too. */
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        if (is_string($email)) {
            $this->merge(['email' => mb_strtolower(trim($email))]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'string', 'email', 'max:200', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9 ()\.\/-]{6,25}$/'],
            'start_page' => ['nullable', 'string', 'regex:/^[a-z0-9-]{1,40}$/'],
            'mail_copy' => ['required', 'boolean'],
            'current_password' => ['nullable', 'string', 'max:1024'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var User $user */
            $user = $this->user();
            if ($validator->errors()->isNotEmpty() || ! $this->emailChanged($user)) {
                return;
            }
            $password = $this->input('current_password');
            if (! is_string($password) || $password === '' || ! Hash::check($password, $user->password)) {
                $validator->errors()->add('current_password', __('auth.profile_password_needed'));
            }
        }];
    }

    public function emailChanged(User $user): bool
    {
        return $this->email() !== mb_strtolower($user->email);
    }

    public function name(): string
    {
        return trim(preg_replace('/\s+/', ' ', $this->string('name')->toString()) ?? '');
    }

    public function email(): string
    {
        return mb_strtolower($this->string('email')->trim()->toString());
    }

    public function phone(): ?string
    {
        $phone = trim(preg_replace('/\s+/', ' ', $this->string('phone')->toString()) ?? '');

        return $phone === '' ? null : $phone;
    }

    public function startPage(): string
    {
        return $this->string('start_page')->toString();
    }

    public function mailCopy(): bool
    {
        return $this->boolean('mail_copy');
    }
}
