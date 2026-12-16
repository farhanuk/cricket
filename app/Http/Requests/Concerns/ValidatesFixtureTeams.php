<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

trait ValidatesFixtureTeams
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function fixtureTeamRules(): array
    {
        return [
            'home_team_id' => ['required', 'integer', Rule::exists('teams', 'id')],
            'away_team_id' => ['nullable', 'integer', Rule::exists('teams', 'id')],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $homeTeamId = $this->input('home_team_id');
            $awayTeamId = $this->input('away_team_id');

            if (
                filled($homeTeamId)
                && filled($awayTeamId)
                && (int) $homeTeamId === (int) $awayTeamId
            ) {
                $validator->errors()->add(
                    'away_team_id',
                    __('Away team must be different from home team.'),
                );
            }
        });
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function finalizeFixtureTeamFields(array $validated): array
    {
        if (! array_key_exists('away_team_id', $validated) || $validated['away_team_id'] === '') {
            $validated['away_team_id'] = null;
        }

        return $validated;
    }
}
