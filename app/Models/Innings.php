<?php

namespace App\Models;

use Database\Factories\InningsFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $fixture_id
 * @property int|null $batting_team_id
 * @property int $sequence
 * @property Carbon|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Fixture $fixture
 * @property-read Team|null $battingTeam
 * @property-read Collection<int, Delivery> $deliveries
 * @property-read Collection<int, BattingBlock> $battingBlocks
 */
#[Fillable(['fixture_id', 'batting_team_id', 'sequence', 'completed_at'])]
class Innings extends Model
{
    /** @use HasFactory<InningsFactory> */
    use HasFactory;

    protected $table = 'innings';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'completed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Fixture, $this>
     */
    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function battingTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'batting_team_id');
    }

    /**
     * @return HasMany<Delivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    /**
     * @return HasMany<BattingBlock, $this>
     */
    public function battingBlocks(): HasMany
    {
        return $this->hasMany(BattingBlock::class);
    }

    public function isOurs(): bool
    {
        $this->loadMissing('fixture.season');

        if ($this->batting_team_id === null) {
            return false;
        }

        $teamId = $this->fixture->season?->team_id;

        return $teamId !== null && $this->batting_team_id === $teamId;
    }

    /**
     * Whether any delivery has a recorded striker (vs legacy team-total-only innings).
     */
    public function hasIndividualBatting(): bool
    {
        return $this->deliveries()->whereNotNull('striker_id')->exists();
    }
}
