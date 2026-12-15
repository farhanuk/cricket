<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateFixtureRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'season_id' => ['required', 'integer', Rule::exists('seasons', 'id')],
            'opponent' => ['required', 'string', 'max:255'],
            'played_at' => ['nullable', 'date'],
            'venue' => ['nullable', 'string', 'max:255'],
            'overs' => ['required', 'integer', 'min:1', 'max:50'],
            'balls_per_over' => ['required', 'integer', 'min:1', 'max:12'],
        ];
    }
}
