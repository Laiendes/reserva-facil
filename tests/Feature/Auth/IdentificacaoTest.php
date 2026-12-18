<?php

use App\Models\User;

/*
| US-02 — Identificação da própria conta (GET /api/me). Rastreabilidade: CA-02.3, CA-02.5 e RN-01.
*/

it('devolve somente os dados não sensíveis da própria conta (CA-02.3)', function () {
    $usuario = User::factory()->create(['name' => 'Ana Exemplo', 'email' => 'ana@example.test']);
    $token = emitirToken($this, 'ana@example.test');

    $resposta = chamarComToken($this, 'GET', '/api/me', $token)->assertOk();

    expect($resposta->json())->toBe(['data' => [
        'id' => $usuario->id,
        'name' => 'Ana Exemplo',
        'email' => 'ana@example.test',
        'role' => 'user',
    ]]);
});

it('nunca revela senha, hash de senha ou token na identificação (CA-02.3)', function () {
    $usuario = User::factory()->create(['email' => 'ana@example.test']);
    $token = emitirToken($this, 'ana@example.test');

    $resposta = chamarComToken($this, 'GET', '/api/me', $token)->assertOk();

    foreach (['password', 'remember_token', 'token', 'created_at', 'updated_at'] as $chave) {
        expect($resposta->json('data'))->not->toHaveKey($chave);
    }

    expect($resposta->getContent())->not->toContain($usuario->fresh()->password)
        ->and($resposta->getContent())->not->toContain(explode('|', $token)[1]);
});

it('identifica cada conta pelo próprio token, sem misturar usuários (CA-02.3)', function () {
    User::factory()->create(['email' => 'ana@example.test']);
    $bruno = User::factory()->create(['email' => 'bruno@example.test']);

    $tokenDoBruno = emitirToken($this, 'bruno@example.test');

    expect(chamarComToken($this, 'GET', '/api/me', $tokenDoBruno)->json('data.id'))->toBe($bruno->id);
});

it('identifica um administrador com o perfil admin (CA-02.3)', function () {
    User::factory()->admin()->create(['email' => 'admin@example.test']);
    $token = emitirToken($this, 'admin@example.test');

    chamarComToken($this, 'GET', '/api/me', $token)->assertOk()->assertJsonPath('data.role', 'admin');
});

it('nega /me sem token ou com token inválido, no formato de erro padrão (CA-02.5, RN-01)', function (?string $token) {
    $resposta = chamarComToken($this, 'GET', '/api/me', $token)->assertStatus(401);

    expect($resposta->json())->toBe(['message' => 'Não autenticado.', 'code' => 'unauthenticated']);
})->with([
    'sem token' => [null],
    'token inexistente' => ['999|tokeninexistentetokeninexistentetokeninexistente'],
    'token malformado' => ['lixo'],
]);
