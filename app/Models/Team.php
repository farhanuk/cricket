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
     * @return HasMany<Player, $this>
     */
    public function realPlayers(): HasMany
    {
        return $this->players()->where('is_guest', false);
    }

    /**
     * Find or create a numbered guest slot (Player 1–8) for scoring.
     */
    public function guestSlot(int $number): Player
    {
        $number = max(1, min(8, $number));
        $name = "Player {$number}";

        $existing = $this->players()
            ->where('is_guest', true)
            ->where('name', $name)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return $this->players()->create([
            'name' => $name,
            'squad_number' => $number,
            'active' => true,
            'is_guest' => true,
        ]);
    }

    /**
     * Guest slots Player 1–8 for the scorer UI (created lazily).
     *
     * @return Collection<int, Player>
     */
    public function guestSlotsForScoring(): Collection
    {
        $guests = [];

        for ($number = 1; $number <= 8; $number++) {
            $guests[] = $this->guestSlot($number);
        }

        return new Collection($guests);
    }

    /**
     * Ensure this team has guest slots Player 1–8 (idempotent; no duplicates).
     *
     * @return Collection<int, Player>
     */
    public function ensureGuestRoster(): Collection
    {
        return $this->guestSlotsForScoring();
    }

    /**
     * Active non-guest players for scoring, or guest Player 1–8 when the team has none.
     *
     * @return array{players: Collection<int, Player>, using_guests: bool}
     */
    public function scoringRoster(): array
    {
        $real = $this->realPlayers()
            ->where('active', true)
            ->orderBy('name')
            ->get();

        if ($real->isNotEmpty()) {
            return [
                'players' => $real,
                'using_guests' => false,
            ];
        }

        return [
            'players' => new Collection,
            'using_guests' => true,
        ];
    }

    /**
     * Create a one-off guest/ringer batter (excluded from leaderboards via is_guest).
     */
    public function createRinger(?string $name = null): Player
    {
        $label = trim((string) $name);

        if ($label === '') {
            $label = 'Guest';
        }

        $reusable = $this->findReusableGuest($label);

        if ($reusable !== null) {
            if ($reusable->name !== $label) {
                $reusable->update(['name' => $label]);
            }

            return $reusable;
        }

        return $this->players()->create([
            'name' => $label,
            'squad_number' => null,
            'active' => true,
            'is_guest' => true,
        ]);
    }

    protected function findReusableGuest(string $label): ?Player
    {
        $base = $this->players()
            ->where('is_guest', true)
            ->withoutDeliveryReferences();

        if ($label !== 'Guest') {
            $byName = (clone $base)->where('name', $label)->first();

            if ($byName !== null) {
                return $byName;
            }
        }

        return $base->orderBy('id')->first();
    }

    /**
     * Auto-assign Player 1–8 into the four batting blocks (1&2, 3&4, 5&6, 7&8).
     *
     * @param  Collection<int, Player>|null  $guests
     */
    public function ensureDefaultGuestBlocks(Innings $innings, ?Collection $guests = null): void
    {
        for ($blockNumber = 1; $blockNumber <= 4; $blockNumber++) {
            $offset = ($blockNumber - 1) * 2;

            $playerA = $guests !== null && $guests->has($offset)
                ? $guests->get($offset)
                : $this->guestSlot($offset + 1);
            $playerB = $guests !== null && $guests->has($offset + 1)
                ? $guests->get($offset + 1)
                : $this->guestSlot($offset + 2);

            BattingBlock::query()->updateOrCreate(
                [
                    'innings_id' => $innings->id,
                    'block_number' => $blockNumber,
                ],
                [
                    'player_a_id' => $playerA->id,
                    'player_b_id' => $playerB->id,
                ],
            );
        }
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
