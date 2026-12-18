<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Fields follow data-model.md: spaces.name, spaces.description, spaces.capacity, spaces.opening_time, spaces.closing_time. */
class StoreSpaceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            // The NUL byte is invalid for PostgreSQL text and would end in a 500: reject it as input.
            'name' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
            'description' => ['nullable', 'string', 'not_regex:/\x00/'],
            // Strict integer within the column range (a JSON 2.5, 2.0 or "8" is not a positive integer).
            'capacity' => ['required', 'integer:strict', 'min:1', 'max:2147483647'],
            'opening_time' => ['required', 'date_format:H:i'],
            'closing_time' => ['required', 'date_format:H:i', 'after:opening_time'],
        ];
    }
}
