<?php

namespace App\Http\Requests;

use App\Rules\InstantWithOffsetRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/** Fields follow data-model.md: reservations.space_id, reservations.starts_at, reservations.ends_at. */
class StoreReservationRequest extends FormRequest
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
            'space_id' => ['bail', 'required', 'integer:strict', 'min:1', 'max:9223372036854775807'],
            'starts_at' => ['bail', 'required', new InstantWithOffsetRule],
            'ends_at' => ['bail', 'required', new InstantWithOffsetRule],
            // The owner is always the authenticated user: the key must be absent (even null/empty).
            'user_id' => ['missing'],
        ];
    }

    /** Fallback: rejects user_id when present with a null/empty value. */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (array_key_exists('user_id', $this->all()) && ! $validator->errors()->has('user_id')) {
                    $validator->errors()->add('user_id', __('validation.missing', ['attribute' => 'user_id']));
                }
            },
        ];
    }
}
