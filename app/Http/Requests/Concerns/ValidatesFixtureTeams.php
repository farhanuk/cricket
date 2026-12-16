<?php

namespace App\Http\Requests\Concerns;

use App\Models\Team;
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
            'away_team_id' => [
                Rule::requiredIf(fn (): bool => ! $this->boolean('is_placeholder_opponent')),
                'nullable',
                'integer',
                Rule::exists('teams', 'id'),
            ],
            'is_placeholder_opponent' => ['sometimes', 'boolean'],
        ];
    }

    protected function prepareFixtureTeamValidation(): void
    {
        $this->merge([
            'is_placeholder_opponent' => $this->boolean('is_placeholder_opponent'),
        ]);

        if ($this->boolean('is_placeholder_opponent')) {
            $this->merge([
                'away_team_id' => null,
            ]);
        }
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->boolean('is_placeholder_opponent')) {
                return;
            }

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
        $isPlaceholder = (bool) ($validated['is_placeholder_opponent'] ?? false);

        if ($isPlaceholder) {
            $validated['away_team_id'] = null;
            $validated['opponent'] = 'Placeholder';

            return $validated;
        }

        $away = Team::query()->find($validated['away_team_id'] ?? null);
        $validated['opponent'] = $away?->name ?? 'TBC';

        return $validated;
    }
}
