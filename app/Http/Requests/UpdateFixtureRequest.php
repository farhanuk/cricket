<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFixtureRequest extends FormRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'season_id' => ['required', 'integer', Rule::exists('seasons', 'id')],
            'is_placeholder_opponent' => ['sometimes', 'boolean'],
            'opponent' => [
                Rule::requiredIf(fn (): bool => ! $this->boolean('is_placeholder_opponent')),
                'nullable',
                'string',
                'max:255',
            ],
            'played_at' => ['nullable', 'date'],
            'venue' => ['nullable', 'string', 'max:255'],
            'overs' => ['required', 'integer', 'min:1', 'max:50'],
            'balls_per_over' => ['required', 'integer', 'min:1', 'max:12'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'is_placeholder_opponent' => $this->boolean('is_placeholder_opponent'),
        ]);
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

        if ($validated['is_placeholder_opponent'] ?? false) {
            $validated['opponent'] = filled($validated['opponent'] ?? null)
                ? trim((string) $validated['opponent'])
                : 'Placeholder';
        }

        return $validated;
    }
}
