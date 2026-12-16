<?php

namespace App\Models;

use Database\Factories\FixtureFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $season_id
 * @property int|null $home_team_id
 * @property int|null $away_team_id
 * @property string $opponent
 * @property bool $is_placeholder_opponent
 * @property Carbon|null $played_at
 * @property string|null $venue
 * @property int $overs
 * @property int $balls_per_over
 * @property string $status
 * @property int|null $first_innings_team_id
 * @property bool $track_bowling_wickets
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Season $season
 * @property-read Team|null $homeTeam
 * @property-read Team|null $awayTeam
 * @property-read Collection<int, Selection> $selections
 * @property-read Collection<int, Pair> $pairs
 * @property-read Collection<int, Innings> $innings
 */
#[Fillable(['season_id', 'home_team_id', 'away_team_id', 'opponent', 'is_placeholder_opponent', 'played_at', 'venue', 'overs', 'balls_per_over', 'status', 'first_innings_team_id', 'track_bowling_wickets'])]
class Fixture extends Model
{
    /** @use HasFactory<FixtureFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Season, $this>
     */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function homeTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'home_team_id');
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function awayTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'away_team_id');
    }

    /**
     * @return BelongsTo<Team, $this>
     */
    public function firstInningsTeam(): BelongsTo
    {
        return $this->belongsTo(Team::class, 'first_innings_team_id');
    }

    /**
     * Display label for lists/titles: "Home vs Away" (away falls back to TBC).
     */
    public function matchLabel(): string
    {
        $this->loadMissing(['homeTeam', 'awayTeam']);

        $home = $this->homeTeam?->name ?? 'TBC';
        $away = $this->awayTeam?->name ?? 'TBC';

        return "{$home} vs {$away}";
    }

    /**
     * Name of the team batting in an innings (falls back to opponent string / TBC).
     */
    public function battingSideName(Innings $innings): string
    {
        $innings->loadMissing('battingTeam');

        if ($innings->battingTeam !== null) {
            return $innings->battingTeam->name;
        }

        if ($innings->isOurs()) {
            $this->loadMissing(['homeTeam', 'season.team']);

            return $this->homeTeam?->name
                ?? $this->season?->team?->name
                ?? 'TBC';
        }

        $this->loadMissing('awayTeam');

        return $this->awayTeam?->name ?? ($this->opponent !== '' ? $this->opponent : 'TBC');
    }

    /**
     * Name of the bowling side for an innings (the other fixture team).
     */
    public function bowlingSideName(Innings $innings): string
    {
        $bowlingTeam = $this->bowlingTeamFor($innings);

        if ($bowlingTeam !== null) {
            return $bowlingTeam->name;
        }

        $this->loadMissing(['awayTeam', 'homeTeam', 'season.team']);

        // Legacy fallback relative to season team.
        if ($innings->isOurs()) {
            return $this->awayTeam?->name ?? ($this->opponent !== '' ? $this->opponent : 'TBC');
        }

        return $this->homeTeam?->name
            ?? $this->season?->team?->name
            ?? 'TBC';
    }

    /**
     * The team bowling in an innings (the other of home/away vs batting_team_id).
     */
    public function bowlingTeamFor(Innings $innings): ?Team
    {
        $this->loadMissing(['homeTeam', 'awayTeam', 'season.team']);

        $battingId = $innings->batting_team_id;

        if ($battingId !== null) {
            if ($this->home_team_id !== null && $battingId === $this->home_team_id) {
                return $this->awayTeam;
            }

            if ($this->away_team_id !== null && $battingId === $this->away_team_id) {
                return $this->homeTeam;
            }
        }

        // Legacy: null batting_team_id meant opposition batting → we bowl.
        if ($battingId === null) {
            return $this->homeTeam ?? $this->season?->team;
        }

        return null;
    }

    /**
     * @return HasMany<Selection, $this>
     */
    public function selections(): HasMany
    {
        return $this->hasMany(Selection::class);
    }

    /**
     * @return HasMany<Pair, $this>
     */
    public function pairs(): HasMany
    {
        return $this->hasMany(Pair::class);
    }

    /**
     * @return HasMany<Innings, $this>
     */
    public function innings(): HasMany
    {
        return $this->hasMany(Innings::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'played_at' => 'datetime',
            'is_placeholder_opponent' => 'bool',
            'track_bowling_wickets' => 'bool',
        ];
    }
}
