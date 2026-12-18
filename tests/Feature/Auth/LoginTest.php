<?php

use App\Models\User;

/*
| US-02 — Autenticação (login). Rastreabilidade: CA-02.1, CA-02.2 e RN-01.
| Todos os testes usam tokens Sanctum reais emitidos pelo endpoint.
*/

beforeEach(function () {
    $this->usuario = User::factory()->create(['email' => 'ana@example.test']); // senha: "password"
});

it('autentica com credenciais corretas e devolve um token Bearer que autentica em /me (CA-02.1)', function () {
    $resposta = $this->postJson('/api/login', ['email' => 'ana@example.test', 'password' => 'password'])->assertOk();

    expect($resposta->json('data'))->toHaveKeys(['token', 'token_type', 'user'])
        ->and($resposta->json('data.token_type'))->toBe('Bearer')
        ->and($resposta->json('data.token'))->toBeString()->not->toBeEmpty()
        ->and($resposta->json('data.user.email'))->toBe('ana@example.test')
        ->and($resposta->json('data.user.role'))->toBe('user');

    $me = chamarComToken($this, 'GET', '/api/me', $resposta->json('data.token'))->assertOk();

    expect($me->json('data.id'))->toBe($this->usuario->id);
});

it('normaliza o e-mail no login: maiúsculas e espaços não impedem a autenticação (CA-02.1)', function () {
    $this->postJson('/api/login', ['email' => '  ANA@Example.Test ', 'password' => 'password'])->assertOk();
});

it('persiste somente o hash do token e nunca o token em claro (CA-02.1)', function () {
    $token = emitirToken($this, 'ana@example.test');

    $armazenado = DB::table('personal_access_tokens')->where('tokenable_id', $this->usuario->id)->value('token');

    expect($armazenado)->not->toBe($token)
        ->and($armazenado)->not->toContain($token)
        ->and(hash('sha256', explode('|', $token)[1]))->toBe($armazenado);
});

it('emite tokens sem expiração (CA-02.1)', function () {
    emitirToken($this, 'ana@example.test');

    $token = DB::table('personal_access_tokens')->where('tokenable_id', $this->usuario->id)->first();

    expect($token->expires_at)->toBeNull();
});

it('não expõe senha, hash de senha nem hash do token na resposta de login (CA-02.1)', function () {
    $resposta = $this->postJson('/api/login', ['email' => 'ana@example.test', 'password' => 'password'])->assertOk();

    $armazenado = DB::table('personal_access_tokens')->where('tokenable_id', $this->usuario->id)->value('token');
    $user = $resposta->json('data.user');

    expect($user)->not->toHaveKey('password')
        ->and($resposta->getContent())->not->toContain($this->usuario->fresh()->password)
        ->and($resposta->getContent())->not->toContain($armazenado);
});

it('rejeita senha incorreta e e-mail inexistente com a mesma 401 e a mesma mensagem genérica (CA-02.2)', function () {
    $senhaErrada = $this->postJson('/api/login', ['email' => 'ana@example.test', 'password' => 'errada-123'])->assertStatus(401);
    $inexistente = $this->postJson('/api/login', ['email' => 'ninguem@example.test', 'password' => 'errada-123'])->assertStatus(401);

    expect($senhaErrada->json())->toBe(['message' => 'Credenciais inválidas.', 'code' => 'invalid_credentials'])
        ->and($inexistente->json())->toBe($senhaErrada->json());
});

it('não emite token quando as credenciais são inválidas (CA-02.2)', function () {
    $this->postJson('/api/login', ['email' => 'ana@example.test', 'password' => 'errada-123'])->assertStatus(401);
    $this->postJson('/api/login', ['email' => 'ninguem@example.test', 'password' => 'errada-123'])->assertStatus(401);

    expect(DB::table('personal_access_tokens')->count())->toBe(0);
});

it('rejeita login sem e-mail ou sem senha com 422 (CA-02.1)', function (array $dados, string $campo) {
    $resposta = $this->postJson('/api/login', $dados)->assertStatus(422);

    expect($resposta->json('errors'))->toHaveKey($campo);
})->with([
    'sem e-mail' => [['password' => 'password'], 'email'],
    'sem senha' => [['email' => 'ana@example.test'], 'password'],
]);

it('limita as tentativas de login a 5 por minuto e responde 429 na sexta (CA-02.2)', function () {
    foreach (range(1, 5) as $tentativa) {
        $this->postJson('/api/login', ['email' => 'ana@example.test', 'password' => 'errada-123'])->assertStatus(401);
    }

    $resposta = $this->postJson('/api/login', ['email' => 'ana@example.test', 'password' => 'errada-123'])->assertStatus(429);

    expect($resposta->json())->toBe(['message' => 'Muitas tentativas. Tente novamente mais tarde.', 'code' => 'too_many_attempts'])
        ->and($resposta->headers->has('Retry-After'))->toBeTrue();
});

it('mantém o bloqueio mesmo com a senha correta durante o excesso de tentativas (CA-02.2)', function () {
    foreach (range(1, 5) as $tentativa) {
        $this->postJson('/api/login', ['email' => 'ana@example.test', 'password' => 'errada-123']);
    }

    $this->postJson('/api/login', ['email' => 'ana@example.test', 'password' => 'password'])->assertStatus(429);
});

it('conta as tentativas por e-mail normalizado: variações de maiúsculas compartilham o limite (CA-02.2)', function () {
    foreach (['ana@example.test', 'ANA@example.test', ' Ana@Example.Test', 'ana@EXAMPLE.test', 'aNa@example.test'] as $email) {
        $this->postJson('/api/login', ['email' => $email, 'password' => 'errada-123'])->assertStatus(401);
    }

    $this->postJson('/api/login', ['email' => 'ANA@EXAMPLE.TEST', 'password' => 'errada-123'])->assertStatus(429);
});

it('não limita outro e-mail nem outro endereço IP enquanto um par está bloqueado (CA-02.2)', function () {
    foreach (range(1, 5) as $tentativa) {
        $this->postJson('/api/login', ['email' => 'ana@example.test', 'password' => 'errada-123']);
    }
    $this->postJson('/api/login', ['email' => 'ana@example.test', 'password' => 'errada-123'])->assertStatus(429);

    $this->postJson('/api/login', ['email' => 'outra@example.test', 'password' => 'errada-123'])->assertStatus(401);

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])
        ->postJson('/api/login', ['email' => 'ana@example.test', 'password' => 'password'])
        ->assertOk();
});

it('libera novas tentativas depois que a janela de um minuto expira (CA-02.2)', function () {
    foreach (range(1, 6) as $tentativa) {
        $this->postJson('/api/login', ['email' => 'ana@example.test', 'password' => 'errada-123']);
    }

    $this->travel(61)->seconds();

    $this->postJson('/api/login', ['email' => 'ana@example.test', 'password' => 'password'])->assertOk();
});

it('responde 422, e não 500, quando o e-mail é enviado como array ou objeto (CA-02.1)', function (mixed $email) {
    $resposta = $this->postJson('/api/login', ['email' => $email, 'password' => 'password'])->assertStatus(422);

    expect($resposta->json('code'))->toBe('validation_failed')
        ->and($resposta->json('errors'))->toHaveKey('email')
        ->and(DB::table('personal_access_tokens')->count())->toBe(0);
})->with([
    'array' => [['ana@example.test']],
    'objeto' => [['a' => 'b']],
    'número' => [123],
    'booleano' => [true],
]);

it('responde 422, e não 500, quando a senha é enviada como array (CA-02.1)', function () {
    $this->postJson('/api/login', ['email' => 'ana@example.test', 'password' => ['password']])
        ->assertStatus(422)
        ->assertJsonValidationErrors('password');
});

it('não autentica nem causa 500 com caractere nulo na senha ou no e-mail, mantendo a resposta genérica (CA-02.2)', function (string $email, string $senha) {
    $resposta = $this->postJson('/api/login', ['email' => $email, 'password' => $senha])->assertStatus(401);

    expect($resposta->json())->toBe(['message' => 'Credenciais inválidas.', 'code' => 'invalid_credentials'])
        ->and(DB::table('personal_access_tokens')->count())->toBe(0);
})->with([
    'senha com nulo em conta existente' => ['ana@example.test', "password\0"],
    'senha só com prefixo correto e nulo' => ['ana@example.test', "pass\0word"],
    'senha com nulo em conta inexistente' => ['ninguem@example.test', "password\0"],
    'e-mail com nulo no meio' => ["ana\0@example.test", 'password'],
    'e-mail e senha com nulo' => ["ninguem\0@example.test", "x\0y"],
]);

it('bloqueia a sexta tentativa com 429 depois de cinco logins bem-sucedidos, sem emitir token adicional (CA-02.2)', function () {
    foreach (range(1, 5) as $tentativa) {
        $this->postJson('/api/login', ['email' => 'ana@example.test', 'password' => 'password'])->assertOk();
    }

    expect(DB::table('personal_access_tokens')->where('tokenable_id', $this->usuario->id)->count())->toBe(5);

    $resposta = $this->postJson('/api/login', ['email' => 'ana@example.test', 'password' => 'password'])->assertStatus(429);

    expect($resposta->json('code'))->toBe('too_many_attempts')
        ->and($resposta->json())->not->toHaveKey('data')
        ->and(DB::table('personal_access_tokens')->where('tokenable_id', $this->usuario->id)->count())->toBe(5);
});
