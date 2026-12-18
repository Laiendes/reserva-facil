<?php

namespace App\Rules;

use App\Repositories\UserRepository;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** E-mail must not belong to an existing account (case-insensitive); lookup goes through the Repository. */
class EmailNotTakenRule implements ValidationRule
{
    public function __construct(private readonly UserRepository $userRepository) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && $this->userRepository->emailExists($value)) {
            $fail('validation.unique')->translate();
        }
    }
}
