<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Partial update. Fields follow data-model.md: spaces.capacity, spaces.opening_time,
 * spaces.closing_time and spaces.is_active. Opening < closing is also checked against the
 * stored values (merged) by the Service under the lock when only one of them is sent.
 */
class UpdateSpaceRequest extends FormRequest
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
        $closing = ['sometimes', 'required', 'date_format:H:i'];

        if ($this->has('opening_time')) {
            $closing[] = 'after:opening_time';
        }

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255', 'not_regex:/\x00/'],
            'description' => ['sometimes', 'nullable', 'string', 'not_regex:/\x00/'],
            'capacity' => ['sometimes', 'required', 'integer:strict', 'min:1', 'max:2147483647'],
            'opening_time' => ['sometimes', 'required', 'date_format:H:i'],
            'closing_time' => $closing,
            'is_active' => ['sometimes', 'required', 'boolean:strict'],
        ];
    }
}
