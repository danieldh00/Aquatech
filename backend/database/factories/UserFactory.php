<?php

namespace Database\Factories;

use App\Domains\Team\Rights;
use App\Domains\Team\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Confirmed TOTP 2FA. Mandatory for users with the right `beheer` on every API route except /api/me and
     * /api/status (RequireConfirmedTwoFactor).
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
            'two_factor_recovery_codes' => encrypt((string) json_encode(['code-one-1234', 'code-two-5678'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    /**
     * A user with one of the roles of the organisation (beheerder, installateur, planner, picker, klant or an own role).
     */
    public function withRole(string $key): static
    {
        return $this->state(fn (array $attributes) => [
            'role_id' => Role::query()->where('key', $key)->value('id'),
        ]);
    }

    /**
     * A staff member with an own role that has exactly these rights (plus what they need). A locked right (purchasing,
     * margins, costing) only exists for the fixed role beheerder, so asking for one gives an administrator. With 2FA when
     * these rights ask for it (ADR 0198); `withoutTwoFactor()` after it gives someone who still has to set it up.
     */
    public function withRights(string ...$rights): static
    {
        if (array_any($rights, Rights::isLocked(...))) {
            return $this->admin();
        }

        $factory = Rights::requireTwoFactor(Rights::ofRole($rights)) ? $this->withTwoFactor() : $this;

        return $factory->state(function (array $attributes) use ($rights): array {
            $key = 'rol-'.Str::lower(Str::random(8));
            $role = new Role;
            $role->forceFill(['key' => $key, 'name' => $key, 'kind' => 'medewerker', 'rights' => $rights, 'locked' => false, 'is_default' => false])->save();

            return ['role_id' => $role->id];
        });
    }

    public function withoutTwoFactor(): static
    {
        return $this->state(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]);
    }

    /**
     * Rights this person has on top of the role, and rights taken from this person.
     *
     * @param  list<string>  $added
     * @param  list<string>  $removed
     */
    public function withRightChanges(array $added = [], array $removed = []): static
    {
        return $this->state(fn (array $attributes) => ['right_changes' => ['added' => $added, 'removed' => $removed]]);
    }

    /**
     * A staff member with every right a role may be given: everything but the locked rights of the fixed role beheerder.
     */
    public function staff(): static
    {
        return $this->withRights(...Rights::forKind(Rights::KIND_STAFF))->withTwoFactor();
    }

    /**
     * A staff member with everything that can be given, except these rights and what needs them (Melding: TAK-0547). A test
     * with this user finds a check that is gone; one with a beheerder, or with a role that has little, does not.
     */
    public function staffWithout(string ...$rights): static
    {
        return $this->staff()->withRightChanges([], array_values($rights));
    }

    /**
     * A beheerder who can use every route: role beheerder plus confirmed 2FA.
     */
    public function admin(): static
    {
        return $this->withRole('beheerder')->withTwoFactor();
    }

    public function disabled(): static
    {
        return $this->state(fn (array $attributes) => [
            'disabled_at' => now(),
        ]);
    }

    /**
     * Invited, but the password has not been set yet.
     */
    public function invited(): static
    {
        return $this->state(fn (array $attributes) => [
            'must_change_password' => true,
        ]);
    }
}
