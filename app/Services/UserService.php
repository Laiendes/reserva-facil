<?php

namespace App\Services;

use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Support\Facades\Hash;

class UserService
{
    public function __construct(private readonly UserRepository $userRepository) {}

    /**
     * Registers a common account (RN-13: the profile is never chosen by the caller).
     *
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function register(array $data): User
    {
        return $this->userRepository->create([
            'name' => $data['name'],
            'email' => $data['email'],
            // Hashed here, explicitly. The Model's `hashed` cast keeps a value already hashed, so no double hash.
            'password' => Hash::make($data['password']),
        ]);
    }

    /**
     * Provisions an administrator (local command only; never reachable over HTTP).
     *
     * @param  array{name: string, email: string, password: string}  $data
     */
    public function createAdmin(array $data): User
    {
        return $this->userRepository->createAdmin([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password']),
        ]);
    }
}
