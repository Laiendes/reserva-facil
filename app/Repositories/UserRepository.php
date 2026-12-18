<?php

namespace App\Repositories;

use App\Enums\UserRoleEnum;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class UserRepository
{
    /** Real name of the unique constraint on users.email (see the users migration). */
    private const EMAIL_UNIQUE_CONSTRAINT = 'users_email_unique';

    public function emailExists(string $email): bool
    {
        return User::query()->where('email', mb_strtolower($email))->exists();
    }

    /**
     * Creates a common account. The role is fixed here, never taken from the input.
     *
     * @param  array{name: string, email: string, password: string}  $attributes
     */
    public function create(array $attributes): User
    {
        return $this->persist($attributes, UserRoleEnum::User);
    }

    /**
     * Creates an administrator. Only the local provisioning command reaches this (never HTTP).
     *
     * @param  array{name: string, email: string, password: string}  $attributes
     */
    public function createAdmin(array $attributes): User
    {
        return $this->persist($attributes, UserRoleEnum::Admin);
    }

    /**
     * A unique-index violation (concurrent sign-ups) is translated to the same 422 as the rule.
     *
     * @param  array{name: string, email: string, password: string}  $attributes
     */
    private function persist(array $attributes, UserRoleEnum $role): User
    {
        $user = new User([
            'name' => $attributes['name'],
            'email' => mb_strtolower($attributes['email']),
            'password' => $attributes['password'],
        ]);
        $user->role = $role;

        try {
            // Own (nested: savepoint) transaction: in PostgreSQL a unique violation aborts the enclosing transaction.
            DB::transaction(fn () => $user->save());
        } catch (UniqueConstraintViolationException $exception) {
            // Only the e-mail unique index is a duplicate e-mail; any other violation propagates.
            if (! str_contains($exception->getMessage(), self::EMAIL_UNIQUE_CONSTRAINT)) {
                throw $exception;
            }

            throw ValidationException::withMessages(['email' => [__('validation.unique', ['attribute' => 'email'])]]);
        }

        return $user;
    }

    public function findByEmail(string $email): ?User
    {
        return User::query()->where('email', mb_strtolower($email))->first();
    }

    /**
     * Issues a personal access token (no expiration) and returns the plain-text value, shown only once.
     */
    public function issueToken(User $user, string $name): string
    {
        return $user->createToken($name)->plainTextToken;
    }

    /**
     * Revokes only the token used by the current request; the user's other tokens stay valid.
     */
    public function revokeCurrentToken(User $user): void
    {
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }
    }
}
