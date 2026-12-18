<?php

namespace App\Http\Requests;

use App\Rules\EmailNotTakenRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(EmailNotTakenRule $emailNotTaken): array
    {
        return [
            'name' => ['required', 'string', 'max:255', 'not_regex:/\x00/'],
            'email' => ['bail', 'required', 'string', 'email', 'max:255', $emailNotTaken],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            // The profile can never be chosen by the client: the keys must be absent (even null/empty).
            'role' => ['missing'],
            'is_admin' => ['missing'],
        ];
    }

    /** Fallback: rejects the forbidden keys when present with a null/empty value. */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                foreach (['role', 'is_admin'] as $key) {
                    if (array_key_exists($key, $this->all()) && ! $validator->errors()->has($key)) {
                        $validator->errors()->add($key, __('validation.missing', ['attribute' => $key]));
                    }
                }
            },
        ];
    }
}
