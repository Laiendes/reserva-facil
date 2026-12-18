<?php

use App\Enums\UserRoleEnum;
use App\Models\User;
use App\Repositories\UserRepository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/*
| US-01 — Cadastrar conta comum. Rastreabilidade: CA-01.1 a CA-01.4 e RN-13.
*/

function dadosValidos(array $sobrescrever = []): array
{
    return array_merge([
        'name' => 'Ana Exemplo',
        'email' => 'ana@example.test',
        'password' => 'senha-segura-123',
        'password_confirmation' => 'senha-segura-123',
    ], $sobrescrever);
}

// CA-01.1 -------------------------------------------------------------------------------------

it('cria uma conta comum com dados válidos e responde 201 com o usuário (CA-01.1)', function () {
    $resposta = $this->postJson('/api/register', dadosValidos())->assertCreated();

    expect($resposta->json('data'))->toHaveKeys(['id', 'name', 'email', 'role'])
        ->and($resposta->json('data.name'))->toBe('Ana Exemplo')
        ->and($resposta->json('data.email'))->toBe('ana@example.test')
        ->and($resposta->json('data.role'))->toBe('user');

    $usuario = User::query()->where('email', 'ana@example.test')->firstOrFail();
    expect($usuario->role)->toBe(UserRoleEnum::User);
});

it('normaliza o e-mail para minúsculas ao cadastrar (CA-01.1)', function () {
    $this->postJson('/api/register', dadosValidos(['email' => 'Ana.Maiusculas@Example.TEST']))
        ->assertCreated()
        ->assertJsonPath('data.email', 'ana.maiusculas@example.test');

    expect(User::query()->where('email', 'ana.maiusculas@example.test')->exists())->toBeTrue();
});

it('aceita senha com exatamente 8 caracteres e sem regras de complexidade (CA-01.1)', function () {
    $this->postJson('/api/register', dadosValidos(['password' => 'aaaaaaaa', 'password_confirmation' => 'aaaaaaaa']))
        ->assertCreated();
});

// CA-01.2 -------------------------------------------------------------------------------------

it('rejeita o cadastro com dados inválidos, sem criar conta (CA-01.2)', function (array $alteracoes, string $campo) {
    $dados = array_merge(dadosValidos(), $alteracoes);
    foreach ($alteracoes as $chave => $valor) {
        if ($valor === '__remover__') {
            unset($dados[$chave]);
        }
    }

    $resposta = $this->postJson('/api/register', $dados)->assertStatus(422);

    expect($resposta->json('code'))->toBe('validation_failed')
        ->and($resposta->json('errors'))->toHaveKey($campo)
        ->and(User::query()->count())->toBe(0);
})->with([
    'sem nome' => [['name' => '__remover__'], 'name'],
    'nome vazio' => [['name' => ''], 'name'],
    'sem e-mail' => [['email' => '__remover__'], 'email'],
    'e-mail inválido' => [['email' => 'nao-e-um-email'], 'email'],
    'e-mail sem domínio' => [['email' => 'ana@'], 'email'],
    'sem senha' => [['password' => '__remover__', 'password_confirmation' => '__remover__'], 'password'],
    'senha com menos de 8 caracteres' => [['password' => 'curta12', 'password_confirmation' => 'curta12'], 'password'],
    'sem confirmação de senha' => [['password_confirmation' => '__remover__'], 'password'],
    'confirmação diferente' => [['password_confirmation' => 'outra-senha-123'], 'password'],
]);

it('rejeita e-mail duplicado, sem criar outra conta (CA-01.2)', function () {
    User::factory()->create(['email' => 'ana@example.test']);

    $resposta = $this->postJson('/api/register', dadosValidos())->assertStatus(422);

    expect($resposta->json('errors'))->toHaveKey('email')
        ->and(User::query()->count())->toBe(1);
});

it('rejeita e-mail duplicado que difere apenas por maiúsculas (CA-01.2)', function () {
    User::factory()->create(['email' => 'ana@example.test']);

    $resposta = $this->postJson('/api/register', dadosValidos(['email' => 'ANA@Example.Test']))->assertStatus(422);

    expect($resposta->json('errors'))->toHaveKey('email')
        ->and(User::query()->count())->toBe(1);
});

it('traduz a violação real do índice único de e-mail em erro de validação no campo email (CA-01.2)', function () {
    User::factory()->create(['email' => 'ana@example.test']);

    // Corrida: a regra já passou, mas o índice único users_email_unique do PostgreSQL barra a gravação.
    try {
        app(UserRepository::class)->create(['name' => 'Outra Ana', 'email' => 'ana@example.test', 'password' => 'hash']);
        $this->fail('Era esperada uma ValidationException.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('email')
            ->and($exception->errors())->toHaveCount(1);
    }

    expect(User::query()->count())->toBe(1);
});

it('responde 422 pelo endpoint quando a validação inicial não detecta a duplicidade, mas o índice único barra (CA-01.2)', function () {
    User::factory()->create(['email' => 'ana@example.test']);

    // Só a consulta da regra é substituída (não vê o e-mail existente); a gravação e o índice único são reais.
    $this->partialMock(UserRepository::class, fn ($mock) => $mock->shouldReceive('emailExists')->andReturnFalse());

    $resposta = $this->postJson('/api/register', dadosValidos())->assertStatus(422);

    expect($resposta->json('code'))->toBe('validation_failed')
        ->and($resposta->json('errors'))->toHaveKey('email')
        ->and(User::query()->count())->toBe(1);
});

it('não converte outra violação de unicidade em e-mail duplicado (CA-01.2)', function () {
    // Colide a chave primária de verdade: o id explícito é exatamente o próximo valor da sequência.
    $proximo = DB::selectOne("select nextval('users_id_seq') as valor")->valor + 1;
    DB::table('users')->insert([
        'id' => $proximo, 'name' => 'Existente', 'email' => 'existente@example.test',
        'password' => 'hash', 'role' => 'user',
    ]);

    expect(fn () => app(UserRepository::class)->create(['name' => 'Nova', 'email' => 'nova@example.test', 'password' => 'hash']))
        ->toThrow(UniqueConstraintViolationException::class);

    expect(User::query()->where('email', 'nova@example.test')->exists())->toBeFalse();
});

it('não consulta o Repository quando o e-mail é inválido (bail) (CA-01.2)', function () {
    $this->partialMock(UserRepository::class, fn ($mock) => $mock->shouldReceive('emailExists')->never());

    $this->postJson('/api/register', dadosValidos(['email' => 'nao-e-um-email']))
        ->assertStatus(422)
        ->assertJsonValidationErrors('email');
});

// CA-01.3 / RN-13 -----------------------------------------------------------------------------

it('rejeita as chaves role e is_admin presentes, mesmo nulas ou vazias, sem criar conta (CA-01.3, RN-13)', function (string $chave, mixed $valor) {
    $resposta = $this->postJson('/api/register', dadosValidos([$chave => $valor]))->assertStatus(422);

    expect($resposta->json('errors'))->toHaveKey($chave)
        ->and(User::query()->count())->toBe(0)
        ->and(User::query()->where('role', UserRoleEnum::Admin->value)->exists())->toBeFalse();
})->with(function () {
    $valores = ['"admin"' => 'admin', '"user"' => 'user', 'true' => true, 'null' => null, 'vazio' => '', 'zero' => 0];
    foreach (['role', 'is_admin'] as $chave) {
        foreach ($valores as $rotulo => $valor) {
            yield "$chave = $rotulo" => [$chave, $valor];
        }
    }
});

it('nunca cria administrador pelo cadastro público (CA-01.3, RN-13)', function () {
    $this->postJson('/api/register', dadosValidos(['role' => 'admin', 'is_admin' => true]))->assertStatus(422);
    $this->postJson('/api/register', dadosValidos(['email' => 'outra@example.test']))->assertCreated();

    expect(User::query()->where('role', UserRoleEnum::Admin->value)->count())->toBe(0)
        ->and(User::query()->where('email', 'outra@example.test')->value('role'))->toBe(UserRoleEnum::User);
});

// CA-01.4 -------------------------------------------------------------------------------------

it('não revela senha nem hash em nenhuma resposta de cadastro (CA-01.4)', function () {
    $sucesso = $this->postJson('/api/register', dadosValidos())->assertCreated();
    $falha = $this->postJson('/api/register', dadosValidos())->assertStatus(422);

    foreach ([$sucesso, $falha] as $resposta) {
        $dados = $resposta->json('data') ?? [];

        expect($dados)->not->toHaveKey('password')
            ->and($dados)->not->toHaveKey('password_confirmation')
            ->and($resposta->json())->not->toHaveKey('password')
            ->and($resposta->json())->not->toHaveKey('password_confirmation')
            ->and($resposta->getContent())->not->toContain('senha-segura-123')
            ->and($resposta->getContent())->not->toContain('$2y$');
    }
});

it('armazena a senha somente como hash verificável (CA-01.4)', function () {
    $this->postJson('/api/register', dadosValidos())->assertCreated();

    $armazenada = User::query()->where('email', 'ana@example.test')->value('password');

    expect($armazenada)->not->toBe('senha-segura-123')
        ->and(Hash::isHashed($armazenada))->toBeTrue()
        ->and(Hash::check('senha-segura-123', $armazenada))->toBeTrue();
});

it('não armazena diretamente uma senha enviada em formato de hash bcrypt válido (CA-01.4)', function () {
    $senhaEmFormatoDeHash = Hash::make('outra-senha-original'); // string bcrypt válida, enviada como se fosse a senha

    $resposta = $this->postJson('/api/register', dadosValidos([
        'password' => $senhaEmFormatoDeHash,
        'password_confirmation' => $senhaEmFormatoDeHash,
    ]))->assertCreated();

    $armazenada = User::query()->where('email', 'ana@example.test')->value('password');

    expect($armazenada)->not->toBe($senhaEmFormatoDeHash)
        ->and(Hash::check($senhaEmFormatoDeHash, $armazenada))->toBeTrue()
        ->and(Hash::check('outra-senha-original', $armazenada))->toBeFalse()
        ->and($resposta->json('data'))->not->toHaveKey('password')
        ->and($resposta->getContent())->not->toContain($senhaEmFormatoDeHash)
        ->and($resposta->getContent())->not->toContain($armazenada);
});

it('aplica o hash uma única vez: a senha original verifica contra o valor armazenado (CA-01.4)', function () {
    $this->postJson('/api/register', dadosValidos())->assertCreated();

    $armazenada = User::query()->where('email', 'ana@example.test')->value('password');

    expect(Hash::check('senha-segura-123', $armazenada))->toBeTrue()
        ->and(Hash::info($armazenada)['algoName'])->toBe('bcrypt');
});

it('rejeita nome com byte nulo interno com 422 em name, sem criar conta (CA-01.2)', function () {
    $resposta = $this->postJson('/api/register', dadosValidos(['name' => "Ana\0Exemplo"]))->assertStatus(422);

    expect($resposta->json('code'))->toBe('validation_failed')
        ->and($resposta->json('errors'))->toHaveKey('name')
        ->and(User::query()->count())->toBe(0);
});
