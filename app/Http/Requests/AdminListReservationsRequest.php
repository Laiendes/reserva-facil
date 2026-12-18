<?php

namespace App\Http\Requests;

use App\Enums\ReservationStatusEnum;
use App\Repositories\SpaceRepository;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filters of the administrative reservation list (all optional, combined with AND): `space_id` (an existing
 * space, checked through the Repository), `from` and `to` (Y-m-d local days, informed together, from <= to,
 * past dates allowed because the list includes the history) and `status`, plus the pagination of the personal
 * list. Fields follow data-model.md: reservations.space_id and reservations.status.
 */
class AdminListReservationsRequest extends FormRequest
{
    private const DATE = '/^\d{4}-\d{2}-\d{2}$/D';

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
            'page' => ['sometimes', 'integer', 'min:1', 'max:2147483647'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.config('reservafacil.pagination.max')],
            'space_id' => [
                'bail', 'sometimes', 'integer', 'min:1', 'max:9223372036854775807',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (app(SpaceRepository::class)->findById((int) $value) === null) {
                        $fail('O espaço informado não existe.');
                    }
                },
            ],
            'status' => ['sometimes', 'string', Rule::enum(ReservationStatusEnum::class)],
            'from' => ['bail', 'required_with:to', 'string', 'regex:'.self::DATE, 'date_format:Y-m-d', $this->realCalendarDay()],
            'to' => [
                'bail', 'required_with:from', 'string', 'regex:'.self::DATE, 'date_format:Y-m-d', $this->realCalendarDay(),
                function (string $attribute, mixed $value, Closure $fail): void {
                    $from = $this->input('from');

                    // Zero-padded Y-m-d: text order is calendar order. Only compared when "from" is itself valid.
                    if (is_string($from) && preg_match(self::DATE, $from) === 1 && checkdate((int) substr($from, 5, 2), (int) substr($from, 8, 2), (int) substr($from, 0, 4)) && $value < $from) {
                        $fail('A data final deve ser igual ou posterior à data inicial.');
                    }
                },
            ],
        ];
    }

    /**
     * Explicit calendar check: `date_format` accepts year 0000, which does not exist in the calendar and
     * which PostgreSQL rejects (it would be a 500). checkdate() accepts only years 1 to 32767.
     */
    private function realCalendarDay(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value) || preg_match(self::DATE, $value) !== 1
                || ! checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4))) {
                $fail('O campo :attribute deve ser uma data válida no formato AAAA-MM-DD.');
            }
        };
    }

    public function page(): int
    {
        return (int) $this->validated('page', 1);
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', config('reservafacil.pagination.default'));
    }

    /**
     * @return array{space_id?: int, status?: string, from?: string, to?: string}
     */
    public function filters(): array
    {
        $validated = $this->safe()->only(['space_id', 'status', 'from', 'to']);

        return array_filter(
            ['space_id' => isset($validated['space_id']) ? (int) $validated['space_id'] : null] + $validated,
            fn ($value) => $value !== null,
        );
    }
}
