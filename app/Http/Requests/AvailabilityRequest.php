<?php

namespace App\Http\Requests;

use App\Support\BusinessClock;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Query string of the availability endpoint: `date` is required, a real calendar day written Y-m-d,
 * and today or later in the business timezone (not in UTC).
 */
class AvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'date' => [
                'bail', 'required', 'string', 'regex:/^\d{4}-\d{2}-\d{2}$/D', 'date_format:Y-m-d',
                function (string $attribute, mixed $value, Closure $fail): void {
                    // Both are zero-padded Y-m-d, so text order is calendar order.
                    if ($value < app(BusinessClock::class)->today()) {
                        $fail('A data não pode estar no passado.');
                    }
                },
            ],
        ];
    }

    public function queryDate(): string
    {
        return $this->validated('date');
    }
}
