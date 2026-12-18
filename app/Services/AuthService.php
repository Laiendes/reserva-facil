<?php

namespace App\Services;

use App\Exceptions\Domain\InvalidCredentialsException;
use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    private const TOKEN_NAME = 'api';

    /** Internal, fixed value hashed for unknown accounts: never client input. */
    private const DUMMY_PASSWORD = 'reservafacil-internal-dummy-password';

    public function __construct(private readonly UserRepository $userRepository) {}

    /**
     * Validates the credentials and asks the Repository for a token. Unknown e-mail and wrong
     * password fail identically (same exception, similar cost) so the account's existence is not revealed.
     *
     * @return array{user: User, token: string}
     */
    public function login(string $email, string $password): array
    {
        // A NUL byte truncates bcrypt input (so "password\0x" would verify as "password") and is
        // invalid for PostgreSQL text: such credentials are rejected like any other wrong credential.
        $user = $this->containsNul($email) || $this->containsNul($password)
            ? null
            : $this->userRepository->findByEmail($email);

        if ($user === null) {
            Hash::make(self::DUMMY_PASSWORD); // cost comparable to a real verification

            throw new InvalidCredentialsException;
        }

        if (! Hash::check($password, $user->password)) {
            throw new InvalidCredentialsException;
        }

        return ['user' => $user, 'token' => $this->userRepository->issueToken($user, self::TOKEN_NAME)];
    }

    /** Ends only the current session: the Repository revokes the token used in this request. */
    public function logout(User $user): void
    {
        $this->userRepository->revokeCurrentToken($user);
    }

    private function containsNul(string $value): bool
    {
        return str_contains($value, "\0");
    }
}
