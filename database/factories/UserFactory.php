<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => 'EMP'.str_pad(fake()->unique()->numberBetween(1, 999999), 6, '0', STR_PAD_LEFT),
            'company_id' => User::BANDUNG_COMPANY_ID,
            'company_name' => 'PT. Techno Multi Utama',
            'position_id' => 'PO001',
            'full_name' => fake()->name(),
            'id_number' => (string) fake()->unique()->numberBetween(100000, 999999999),
            'email' => fake()->unique()->safeEmail(),
            'no_tlpn' => fake()->numerify('08##########'),
            'is_claim' => 1,
            'is_exit' => 1,
            'role' => 'pic',
        ];
    }

    public function branch(string $branch): static
    {
        $isBandung = strtolower(trim($branch)) === User::BRANCH_BANDUNG;

        return $this->state(fn () => [
            'company_id' => $isBandung ? User::BANDUNG_COMPANY_ID : 'CM001',
            'company_name' => $isBandung ? 'PT. Techno Multi Utama' : 'PT. Aman Rejeki Indonesia',
        ]);
    }

    public function role(string $role): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => $role,
        ]);
    }

    /**
     * @param  array<int, string>  $roles
     */
    public function roles(array $roles): static
    {
        return $this->afterCreating(function (User $user) use ($roles): void {
            $user->syncRoles($roles);
        });
    }
}
