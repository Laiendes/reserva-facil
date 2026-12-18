<?php

namespace App\Console\Commands;

use App\Rules\EmailNotTakenRule;
use App\Services\UserService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Console\Exception\RuntimeException;

/**
 * Provisions an administrator locally. The password is read from a hidden prompt (interactive) or from
 * ADMIN_PASSWORD (non-interactive) and is never a command-line argument or option. It does not
 * promote existing users and is not exposed over HTTP.
 */
class CreateAdminCommand extends Command
{
    protected $signature = 'reservafacil:create-admin {email : E-mail do administrador} {--name= : Nome do administrador}';

    protected $description = 'Cria o administrador inicial (senha por prompt oculto ou ADMIN_PASSWORD)';

    public function handle(UserService $userService, EmailNotTakenRule $emailNotTaken): int
    {
        $password = $this->readPassword();

        if ($password === null) {
            return self::FAILURE;
        }

        $data = [
            'name' => $this->option('name') ?: 'Administrador',
            'email' => mb_strtolower(trim((string) $this->argument('email'))),
            'password' => $password,
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['bail', 'required', 'string', 'email', 'max:255', $emailNotTaken],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            return $this->failWith($validator->errors()->all());
        }

        try {
            $userService->createAdmin($data);
        } catch (ValidationException $exception) {
            return $this->failWith(collect($exception->errors())->flatten()->all());
        }

        $this->info('Administrador criado: '.$data['email']);

        return self::SUCCESS;
    }

    private function readPassword(): ?string
    {
        if (! $this->input->isInteractive()) {
            $password = getenv('ADMIN_PASSWORD');

            if ($password === false || $password === '') {
                $this->components->error('Defina ADMIN_PASSWORD no ambiente (modo não interativo).');

                return null;
            }

            return $password;
        }

        try {
            // No visible-input fallback (second argument false): without hidden input the command fails.
            $password = (string) $this->secret('Senha', false);
            $confirmation = (string) $this->secret('Confirme a senha', false);
        } catch (RuntimeException) {
            $this->components->error('Entrada oculta indisponível neste terminal. Use um terminal interativo (TTY) ou defina ADMIN_PASSWORD em modo não interativo.');

            return null;
        }

        if ($password !== $confirmation) {
            $this->components->error('A confirmação da senha não confere.');

            return null;
        }

        return $password;
    }

    /**
     * @param  array<int, string>  $messages
     */
    private function failWith(array $messages): int
    {
        foreach ($messages as $message) {
            $this->components->error($message);
        }

        return self::FAILURE;
    }
}
