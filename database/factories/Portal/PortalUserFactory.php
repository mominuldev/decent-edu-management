<?php

namespace Database\Factories\Portal;

use App\Models\Branch;
use App\Models\Portal\PortalUser;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<PortalUser>
 */
class PortalUserFactory extends Factory
{
    protected $model = PortalUser::class;

    protected static ?string $password;

    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'organization_id' => fn (array $a) => Branch::find($a['branch_id'])?->organization_id,
            'type' => 'guardian',
            'username' => fake()->unique()->numerify('017########'),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->numerify('017########'),
            'password' => static::$password ??= Hash::make('password'),
            'status' => true,
            'must_reset_password' => false,
        ];
    }

    /** A student's own login, as opposed to a parent's. */
    public function student(): static
    {
        return $this->state(fn () => ['type' => 'student', 'email' => null]);
    }
}
