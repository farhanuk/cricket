<?php

namespace Database\Factories;

use App\Models\Fixture;
use App\Models\Season;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Fixture>
 */
class FixtureFactory extends Factory
{
    protected $model = Fixture::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'season_id' => Season::factory(),
            'played_at' => null,
            'venue' => fake()->city(),
            'overs' => 12,
            'balls_per_over' => 6,
            'status' => 'scheduled',
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Fixture $fixture): void {
            if ($fixture->home_team_id === null) {
                $fixture->loadMissing('season');

                if ($fixture->season?->team_id !== null) {
                    $fixture->update(['home_team_id' => $fixture->season->team_id]);
                }
            }
        });
    }

    /**
     * Fixture with no away team (excluded from standings; match label shows TBC).
     */
    public function withoutAwayTeam(): static
    {
        return $this->state(fn () => [
            'away_team_id' => null,
        ]);
    }
}
