<?php

use App\Models\Reservation;
use App\Models\Space;

/*
| US-04 — Consulta de espaços (GET /api/spaces e GET /api/spaces/{space}).
| Rastreabilidade: CA-04.1, CA-04.2, CA-04.3 e RN-12. Tokens Sanctum reais emitidos pelo login.
*/

beforeEach(function () {
    $this->aurora = Space::factory()->create(['name' => 'Sala Aurora', 'description' => 'Com projetor', 'capacity' => 8, 'opening_time' => '08:00', 'closing_time' => '18:00']);
    $this->boreal = Space::factory()->create(['name' => 'Sala Boreal', 'description' => null, 'capacity' => 4, 'opening_time' => '07:30', 'closing_time' => '19:00']);
    $this->inativo = Space::factory()->inactive()->create(['name' => 'Auditório Antigo', 'capacity' => 50]);
});

it('lista apenas os espaços ativos, ordenados por nome, para o usuário comum (CA-04.1)', function () {
    $resposta = chamarComToken($this, 'GET', '/api/spaces', tokenDeUsuario($this))->assertOk();

    expect(collect($resposta->json('data'))->pluck('id')->all())->toBe([$this->aurora->id, $this->boreal->id])
        ->and(collect($resposta->json('data'))->pluck('is_active')->unique()->all())->toBe([true]);
});

it('lista espaços ativos e inativos, ordenados por nome, para o administrador (CA-04.1)', function () {
    $resposta = chamarComToken($this, 'GET', '/api/spaces', tokenDeAdmin($this))->assertOk();

    expect(collect($resposta->json('data'))->pluck('id')->all())->toBe([$this->inativo->id, $this->aurora->id, $this->boreal->id]);
});

it('devolve a lista sem paginação e vazia quando não há espaços visíveis (CA-04.1)', function () {
    Space::query()->whereKey([$this->aurora->id, $this->boreal->id])->delete();

    $resposta = chamarComToken($this, 'GET', '/api/spaces', tokenDeUsuario($this))->assertOk();

    expect($resposta->json())->toBe(['data' => []]);
});

it('não pagina a lista, mesmo com muitos espaços (CA-04.1)', function () {
    Space::factory()->count(60)->create();

    $resposta = chamarComToken($this, 'GET', '/api/spaces?page=2&per_page=5', tokenDeUsuario($this))->assertOk();

    expect($resposta->json('data'))->toHaveCount(62)
        ->and(array_keys($resposta->json()))->toBe(['data']);
});

it('detalha um espaço ativo para o usuário comum (CA-04.1)', function () {
    $resposta = chamarComToken($this, 'GET', "/api/spaces/{$this->aurora->id}", tokenDeUsuario($this))->assertOk();

    expect($resposta->json('data'))->toBe([
        'id' => $this->aurora->id, 'name' => 'Sala Aurora', 'description' => 'Com projetor',
        'capacity' => 8, 'opening_time' => '08:00', 'closing_time' => '18:00', 'is_active' => true,
    ]);
});

it('detalha espaço inativo para o administrador (CA-04.2)', function () {
    $resposta = chamarComToken($this, 'GET', "/api/spaces/{$this->inativo->id}", tokenDeAdmin($this))->assertOk();

    expect($resposta->json('data.id'))->toBe($this->inativo->id)
        ->and($resposta->json('data.is_active'))->toBeFalse();
});

it('responde 404 padronizado ao usuário comum para espaço inativo, sem revelar que ele existe (CA-04.2, RN-12)', function () {
    $inativo = chamarComToken($this, 'GET', "/api/spaces/{$this->inativo->id}", tokenDeUsuario($this))->assertNotFound();
    $inexistente = chamarComToken($this, 'GET', '/api/spaces/999999', tokenDeUsuario($this, 'bia@example.test'))->assertNotFound();

    expect($inativo->json())->toBe($inexistente->json())
        ->and($inativo->json('code'))->toBe('not_found')
        ->and($inativo->json())->toHaveKeys(['message', 'code']);
});

it('responde 404 padronizado ao administrador para espaço inexistente (CA-04.2)', function () {
    $resposta = chamarComToken($this, 'GET', '/api/spaces/999999', tokenDeAdmin($this))->assertNotFound();

    expect($resposta->json('code'))->toBe('not_found');
});

it('responde 404 padronizado para identificadores fora do intervalo ou não numéricos (CA-04.2)', function (string $id) {
    $token = tokenDeAdmin($this);

    chamarComToken($this, 'GET', "/api/spaces/{$id}", $token)->assertNotFound()->assertJsonPath('code', 'not_found');
})->with([
    'zero' => ['0'],
    'maior que bigint' => ['9223372036854775808'],
    'muito grande' => ['99999999999999999999999999'],
    'texto' => ['abc'],
    'negativo' => ['-1'],
]);

it('aceita o maior bigint válido e responde 404 por inexistência (CA-04.2)', function () {
    chamarComToken($this, 'GET', '/api/spaces/9223372036854775807', tokenDeAdmin($this))->assertNotFound()->assertJsonPath('code', 'not_found');
});

it('expõe somente os campos do contrato, sem reservas, relacionamentos ou dados pessoais (CA-04.3)', function () {
    Reservation::factory()->for($this->aurora)->create();
    $token = tokenDeAdmin($this);

    $lista = chamarComToken($this, 'GET', '/api/spaces', $token)->assertOk();
    $detalhe = chamarComToken($this, 'GET', "/api/spaces/{$this->aurora->id}", $token)->assertOk();

    $campos = ['id', 'name', 'description', 'capacity', 'opening_time', 'closing_time', 'is_active'];

    expect(array_keys($detalhe->json('data')))->toBe($campos);
    collect($lista->json('data'))->each(fn (array $item) => expect(array_keys($item))->toBe($campos));
    expect($lista->getContent())->not->toContain('@')->not->toContain('reservations')->not->toContain('user');
});

it('exige autenticação nas duas rotas, com 401 padronizado (CA-04.3)', function (string $uri) {
    chamarComToken($this, 'GET', $uri, null)->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
})->with([
    'listagem' => ['/api/spaces'],
    'detalhe' => ['/api/spaces/1'],
]);

it('rejeita token inválido nas duas rotas com 401 (CA-04.3)', function (string $uri) {
    chamarComToken($this, 'GET', $uri, '999|tokeninvalido')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
})->with([
    'listagem' => ['/api/spaces'],
    'detalhe' => ['/api/spaces/1'],
]);
