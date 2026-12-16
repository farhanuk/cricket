<?php

namespace App\Models;

use Database\Factories\TeamFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $name
 * @property string|null $short_name
 * @property bool $is_primary
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, Player> $players
 * @property-read Collection<int, Season> $seasons
 * @property-read Collection<int, User> $users
 */
#[Fillable(['name', 'short_name', 'is_primary'])]
class Team extends Model
{
    /** @use HasFactory<TeamFactory> */
    use HasFactory;

    /**
     * Resolve the primary team, falling back to the first team if none is marked primary.
     */
    public static function primary(): ?self
    {
        return static::query()->where('is_primary', true)->first()
            ?? static::query()->orderBy('id')->first();
    }

    /**
     * Resolve the primary team or fail.
     */
    public static function primaryOrFail(): self
    {
        return static::query()->where('is_primary', true)->first()
            ?? static::query()->orderBy('id')->firstOrFail();
    }

    /**
     * @return HasMany<Player, $this>
     */
    public function players(): HasMany
    {
        return $this->hasMany(Player::class);
    }

    /**
     * Ensure this team has guest slots Player 1–8 (idempotent; no duplicates).
     *
     * @return Collection<int, Player>
     */
    public function ensureGuestRoster(): Collection
    {
        $existing = $this->players()
            ->where('is_guest', true)
            ->get()
            ->keyBy('name');

        $guests = collect();

        for ($number = 1; $number <= 8; $number++) {
            $name = "Player {$number}";

            if ($existing->has($name)) {
                $guests->push($existing->get($name));

                continue;
            }

            $guests->push($this->players()->create([
                'name' => $name,
                'squad_number' => $number,
                'active' => true,
                'is_guest' => true,
            ]));
        }

        return new Collection($guests->values()->all());
    }

    /**
     * @return HasMany<Season, $this>
     */
    public function seasons(): HasMany
    {
        return $this->hasMany(Season::class);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'bool',
        ];
    }
}
