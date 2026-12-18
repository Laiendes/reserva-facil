<?php

use App\Models\User;

/*
| US-02 — Encerrar a sessão. Rastreabilidade: CA-02.4 e RN-01. Tokens Sanctum reais.
*/

beforeEach(function () {
    $this->usuario = User::factory()->create(['email' => 'ana@example.test']);
});

it('encerra a sessão com 204 e o mesmo token passa a receber 401 (CA-02.4)', function () {
    $token = emitirToken($this, 'ana@example.test');

    chamarComToken($this, 'GET', '/api/me', $token)->assertOk();
    chamarComToken($this, 'POST', '/api/logout', $token)->assertNoContent();

    $resposta = chamarComToken($this, 'GET', '/api/me', $token)->assertStatus(401);

    expect($resposta->json('code'))->toBe('unauthenticated');
});

it('revoga somente o token usado: outro token do mesmo usuário continua válido (CA-02.4)', function () {
    $tokenA = emitirToken($this, 'ana@example.test');
    $tokenB = emitirToken($this, 'ana@example.test');

    expect(DB::table('personal_access_tokens')->where('tokenable_id', $this->usuario->id)->count())->toBe(2);

    chamarComToken($this, 'POST', '/api/logout', $tokenA)->assertNoContent();

    chamarComToken($this, 'GET', '/api/me', $tokenA)->assertStatus(401);
    chamarComToken($this, 'GET', '/api/me', $tokenB)->assertOk();

    expect(DB::table('personal_access_tokens')->where('tokenable_id', $this->usuario->id)->count())->toBe(1);
});

it('não revoga tokens de outro usuário ao encerrar a própria sessão (CA-02.4)', function () {
    User::factory()->create(['email' => 'bruno@example.test']);
    $tokenDaAna = emitirToken($this, 'ana@example.test');
    $tokenDoBruno = emitirToken($this, 'bruno@example.test');

    chamarComToken($this, 'POST', '/api/logout', $tokenDaAna)->assertNoContent();

    chamarComToken($this, 'GET', '/api/me', $tokenDoBruno)->assertOk();
});

it('permite novo login depois do logout e emite outro token válido (CA-02.4)', function () {
    $primeiro = emitirToken($this, 'ana@example.test');
    chamarComToken($this, 'POST', '/api/logout', $primeiro)->assertNoContent();

    $segundo = emitirToken($this, 'ana@example.test');

    expect($segundo)->not->toBe($primeiro);
    chamarComToken($this, 'GET', '/api/me', $segundo)->assertOk();
});

it('nega o logout sem token ou com token já revogado, no formato de erro padrão (CA-02.4, CA-02.5, RN-01)', function () {
    chamarComToken($this, 'POST', '/api/logout', null)->assertStatus(401)
        ->assertExactJson(['message' => 'Não autenticado.', 'code' => 'unauthenticated']);

    $token = emitirToken($this, 'ana@example.test');
    chamarComToken($this, 'POST', '/api/logout', $token)->assertNoContent();

    chamarComToken($this, 'POST', '/api/logout', $token)->assertStatus(401);
});
