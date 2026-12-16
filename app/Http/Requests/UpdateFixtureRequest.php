<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\ValidatesFixtureTeams;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFixtureRequest extends FormRequest
{
    use ValidatesFixtureTeams;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'season_id' => ['required', 'integer', Rule::exists('seasons', 'id')],
            ...$this->fixtureTeamRules(),
            'played_at' => ['nullable', 'date'],
            'venue' => ['nullable', 'string', 'max:255'],
            'overs' => ['required', 'integer', 'min:1', 'max:50'],
            'balls_per_over' => ['required', 'integer', 'min:1', 'max:12'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->prepareFixtureTeamValidation();
    }

    /**
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null): mixed
    {
        $validated = parent::validated($key, $default);

        if (! is_array($validated)) {
            return $validated;
        }

        return $this->finalizeFixtureTeamFields($validated);
    }
}
