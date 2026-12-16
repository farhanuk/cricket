<?php

namespace Database\Factories;

use App\Models\Player;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Player>
 */
class PlayerFactory extends Factory
{
    protected $model = Player::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'name' => fake()->firstName(),
            'squad_number' => fake()->numberBetween(1, 99),
            'active' => true,
            'is_guest' => false,
        ];
    }

    /**
     * Indicate the player is a guest roster slot.
     */
    public function guest(?int $number = null): static
    {
        $slot = $number ?? fake()->numberBetween(1, 8);

        return $this->state(fn (array $attributes) => [
            'name' => "Player {$slot}",
            'squad_number' => $slot,
            'is_guest' => true,
        ]);
    }
}
