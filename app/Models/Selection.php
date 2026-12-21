<?php

namespace App\Models;

use Database\Factories\SelectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Per-fixture player selection (legacy).
 *
 * Scoring and pairs now use Team::scoringRoster(). The model/table remain until
 * Stage E cleanup drops the `selections` table and related code.
 *
 * @property int $id
 * @property int $fixture_id
 * @property int $player_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Fixture $fixture
 * @property-read Player $player
 */
#[Fillable(['fixture_id', 'player_id'])]
class Selection extends Model
{
    /** @use HasFactory<SelectionFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Fixture, $this>
     */
    public function fixture(): BelongsTo
    {
        return $this->belongsTo(Fixture::class);
    }

    /**
     * @return BelongsTo<Player, $this>
     */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class)->withTrashed();
    }
}
