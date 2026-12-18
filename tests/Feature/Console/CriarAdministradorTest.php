<?php

use App\Console\Commands\CreateAdminCommand;
use App\Enums\UserRoleEnum;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Symfony\Component\Console\Exception\RuntimeException;

/*
| Provisionamento seguro do administrador inicial (reservafacil:create-admin).
| Rastreabilidade: Constituição III, RN-12 e RN-13. A senha nunca é argumento nem opção do comando.
*/

afterEach(function () {
    putenv('ADMIN_PASSWORD');
});

it('cria um administrador com a senha digitada em prompt oculto e confirmada (RN-12)', function () {
    $this->artisan('reservafacil:create-admin', ['email' => 'admin@example.test', '--name' => 'Admin Demo'])
        ->expectsQuestion('Senha', 'senha-do-admin-123')
        ->expectsQuestion('Confirme a senha', 'senha-do-admin-123')
        ->expectsOutputToContain('Administrador criado')
        ->assertSuccessful();

    $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();

    expect($admin->role)->toBe(UserRoleEnum::Admin)
        ->and($admin->name)->toBe('Admin Demo')
        ->and(Hash::check('senha-do-admin-123', $admin->password))->toBeTrue()
        ->and($admin->password)->not->toBe('senha-do-admin-123');
});

it('lê a senha da variável ADMIN_PASSWORD em modo não interativo (RN-12)', function () {
    putenv('ADMIN_PASSWORD=senha-de-automacao-1');

    $this->artisan('reservafacil:create-admin', ['email' => 'admin@example.test', '--no-interaction' => true])
        ->assertSuccessful();

    $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();

    expect($admin->role)->toBe(UserRoleEnum::Admin)
        ->and(Hash::check('senha-de-automacao-1', $admin->password))->toBeTrue();
});

it('não aceita a senha por argumento nem por opção de linha de comando (Constituição III)', function () {
    $definicao = Artisan::all()['reservafacil:create-admin']->getDefinition();

    expect(array_keys($definicao->getArguments()))->toBe(['email'])
        ->and(array_keys($definicao->getOptions()))->not->toContain('password', 'senha');

    expect(fn () => $this->artisan('reservafacil:create-admin', ['email' => 'admin@example.test', '--password' => 'segredo-12345']))
        ->toThrow(InvalidOptionException::class);

    expect(User::query()->count())->toBe(0);
});

it('nunca exibe a senha na saída do comando (Constituição III)', function () {
    putenv('ADMIN_PASSWORD=senha-de-automacao-1');

    $this->artisan('reservafacil:create-admin', ['email' => 'admin@example.test', '--no-interaction' => true])
        ->doesntExpectOutputToContain('senha-de-automacao-1')
        ->assertSuccessful();
});

it('recusa um e-mail já cadastrado sem promover nem alterar o usuário existente (RN-12, RN-13)', function () {
    $existente = User::factory()->create(['email' => 'ana@example.test', 'name' => 'Ana']);
    $hashAntes = $existente->password;
    putenv('ADMIN_PASSWORD=senha-de-automacao-1');

    $this->artisan('reservafacil:create-admin', ['email' => 'ana@example.test', '--no-interaction' => true])
        ->assertFailed();

    $depois = $existente->fresh();

    expect($depois->role)->toBe(UserRoleEnum::User)
        ->and($depois->name)->toBe('Ana')
        ->and($depois->password)->toBe($hashAntes)
        ->and(User::query()->count())->toBe(1);
});

it('recusa e-mail existente que difere apenas por maiúsculas (RN-13)', function () {
    User::factory()->create(['email' => 'ana@example.test']);
    putenv('ADMIN_PASSWORD=senha-de-automacao-1');

    $this->artisan('reservafacil:create-admin', ['email' => 'ANA@Example.Test', '--no-interaction' => true])
        ->assertFailed();

    expect(User::query()->where('role', UserRoleEnum::Admin->value)->count())->toBe(0);
});

it('normaliza o e-mail do administrador para minúsculas', function () {
    putenv('ADMIN_PASSWORD=senha-de-automacao-1');

    $this->artisan('reservafacil:create-admin', ['email' => 'Admin@Example.TEST', '--no-interaction' => true])
        ->assertSuccessful();

    expect(User::query()->where('email', 'admin@example.test')->exists())->toBeTrue();
});

it('aplica as mesmas regras de senha e de e-mail do cadastro, sem criar conta', function (string $email, string $senha) {
    putenv("ADMIN_PASSWORD={$senha}");

    $this->artisan('reservafacil:create-admin', ['email' => $email, '--no-interaction' => true])
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
})->with([
    'senha curta' => ['admin@example.test', 'curta12'],
    'e-mail inválido' => ['nao-e-um-email', 'senha-de-automacao-1'],
]);

it('falha sem criar conta quando a confirmação da senha é diferente', function () {
    $this->artisan('reservafacil:create-admin', ['email' => 'admin@example.test'])
        ->expectsQuestion('Senha', 'senha-do-admin-123')
        ->expectsQuestion('Confirme a senha', 'outra-senha-123')
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});

it('falha sem criar conta em modo não interativo quando ADMIN_PASSWORD não está definida', function () {
    $this->artisan('reservafacil:create-admin', ['email' => 'admin@example.test', '--no-interaction' => true])
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
});

it('usa um nome padrão quando --name não é informado', function () {
    putenv('ADMIN_PASSWORD=senha-de-automacao-1');

    $this->artisan('reservafacil:create-admin', ['email' => 'admin@example.test', '--no-interaction' => true])
        ->assertSuccessful();

    expect(User::query()->where('email', 'admin@example.test')->value('name'))->toBe('Administrador');
});

it('não existe rota HTTP para criar administrador (RN-13)', function () {
    $this->postJson('/api/register', [
        'name' => 'Intruso', 'email' => 'intruso@example.test',
        'password' => 'senha-segura-123', 'password_confirmation' => 'senha-segura-123',
        'role' => 'admin',
    ])->assertStatus(422);

    expect(User::query()->where('role', UserRoleEnum::Admin->value)->count())->toBe(0);
});

it('falha de forma controlada, sem fallback visível, quando a entrada oculta não está disponível (Constituição III)', function () {
    // Substitui secret() para exigir fallback=false e simular um terminal sem entrada oculta.
    $comando = new class extends CreateAdminCommand
    {
        public array $fallbacks = [];

        public function secret($question, $fallback = true)
        {
            $this->fallbacks[] = $fallback;

            throw new RuntimeException('Unable to hide the response.');
        }
    };
    app(Kernel::class)->registerCommand($comando);

    $this->artisan('reservafacil:create-admin', ['email' => 'admin@example.test'])
        ->expectsOutputToContain('Entrada oculta indisponível')
        ->assertFailed();

    expect($comando->fallbacks)->toBe([false])
        ->and(User::query()->count())->toBe(0);
});

it('solicita as duas senhas com o fallback para entrada visível desabilitado (Constituição III)', function () {
    $comando = new class extends CreateAdminCommand
    {
        public array $fallbacks = [];

        public function secret($question, $fallback = true)
        {
            $this->fallbacks[] = $fallback;

            return 'senha-do-admin-123';
        }
    };
    app(Kernel::class)->registerCommand($comando);

    $this->artisan('reservafacil:create-admin', ['email' => 'admin@example.test'])->assertSuccessful();

    expect($comando->fallbacks)->toBe([false, false]);
});
