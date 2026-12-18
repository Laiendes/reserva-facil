<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Pagination of the personal reservation list. The owner is never a parameter: it is the authenticated user.
 * `page` has an upper bound only to keep the SQL offset inside bigint (no 500 on absurd values).
 */
class ListReservationsRequest extends FormRequest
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
            'page' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.config('reservafacil.pagination.max')],
        ];
    }

    public function page(): int
    {
        return (int) $this->validated('page', 1);
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', config('reservafacil.pagination.default'));
    }
}
