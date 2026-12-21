<?php

namespace App\Models;

use Database\Factories\PlayerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $team_id
 * @property string $name
 * @property int|null $squad_number
 * @property bool $active
 * @property bool $is_guest
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read Team $team
 */
#[Fillable(['team_id', 'name', 'squad_number', 'active', 'is_guest'])]
class Player extends Model
{
    /** @use HasFactory<PlayerFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return BelongsTo<Team, $this>
     */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /**
     * Real roster players (exclude guest slots and ringers from management UI).
     *
     * @param  Builder<Player>  $query
     * @return Builder<Player>
     */
    public function scopeReal(Builder $query): Builder
    {
        return $query->where('is_guest', false);
    }

    /**
     * Guests with no striker or bowler deliveries (safe to prune or reuse).
     *
     * @param  Builder<Player>  $query
     * @return Builder<Player>
     */
    public function scopeWithoutDeliveryReferences(Builder $query): Builder
    {
        return $query
            ->whereNotExists(function ($sub) {
                $sub->from('deliveries')
                    ->whereColumn('deliveries.striker_id', 'players.id');
            })
            ->whereNotExists(function ($sub) {
                $sub->from('deliveries')
                    ->whereColumn('deliveries.bowler_id', 'players.id');
            });
    }

    /**
     * Display name for scorecards and match views.
     */
    public function displayName(): string
    {
        if ($this->trashed()) {
            return 'Player removed';
        }

        return $this->name;
    }

    public function hasMatchHistory(): bool
    {
        if (Delivery::query()
            ->where(function ($query) {
                $query->where('striker_id', $this->id)
                    ->orWhere('bowler_id', $this->id);
            })
            ->exists()) {
            return true;
        }

        if (Selection::query()->where('player_id', $this->id)->exists()) {
            return true;
        }

        if (BattingBlock::query()
            ->where(function ($query) {
                $query->where('player_a_id', $this->id)
                    ->orWhere('player_b_id', $this->id);
            })
            ->exists()) {
            return true;
        }

        return Pair::query()
            ->where(function ($query) {
                $query->where('player_a_id', $this->id)
                    ->orWhere('player_b_id', $this->id);
            })
            ->exists();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active' => 'bool',
            'is_guest' => 'bool',
        ];
    }
}
