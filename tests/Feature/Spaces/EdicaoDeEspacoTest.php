<?php

use App\Models\Space;

/*
| US-03 — Edição, ativação e desativação (PATCH /api/spaces/{space}). Rastreabilidade: CA-03.3, CA-03.4 e RN-12.
*/

beforeEach(function () {
    $this->espaco = Space::factory()->create([
        'name' => 'Sala Aurora', 'description' => 'Original', 'capacity' => 8,
        'opening_time' => '08:00', 'closing_time' => '18:00', 'is_active' => true,
    ]);
});

it('permite ao administrador editar todos os dados do espaço (CA-03.3)', function () {
    $token = tokenDeAdmin($this);

    $resposta = enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $token, [
        'name' => 'Sala Boreal', 'description' => 'Nova descrição', 'capacity' => 12,
        'opening_time' => '07:30', 'closing_time' => '19:00',
    ])->assertOk();

    expect($resposta->json('data'))->toBe([
        'id' => $this->espaco->id, 'name' => 'Sala Boreal', 'description' => 'Nova descrição',
        'capacity' => 12, 'opening_time' => '07:30', 'closing_time' => '19:00', 'is_active' => true,
    ]);

    $espaco = $this->espaco->fresh();
    expect($espaco->name)->toBe('Sala Boreal')
        ->and($espaco->capacity)->toBe(12)
        ->and($espaco->opening_time)->toBe('07:30');
});

it('aplica atualização parcial e preserva os demais campos (CA-03.3)', function () {
    $token = tokenDeAdmin($this);

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $token, ['capacity' => 20])->assertOk();

    $espaco = $this->espaco->fresh();
    expect($espaco->capacity)->toBe(20)
        ->and($espaco->name)->toBe('Sala Aurora')
        ->and($espaco->description)->toBe('Original')
        ->and($espaco->opening_time)->toBe('08:00')
        ->and($espaco->closing_time)->toBe('18:00')
        ->and($espaco->is_active)->toBeTrue();
});

it('permite limpar a descrição com null (CA-03.3)', function () {
    $token = tokenDeAdmin($this);

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $token, ['description' => null])
        ->assertOk()
        ->assertJsonPath('data.description', null);
});

it('desativa e reativa o espaço (CA-03.3)', function () {
    $token = tokenDeAdmin($this);

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $token, ['is_active' => false])
        ->assertOk()->assertJsonPath('data.is_active', false);
    expect($this->espaco->fresh()->is_active)->toBeFalse();

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $token, ['is_active' => true])
        ->assertOk()->assertJsonPath('data.is_active', true);
    expect($this->espaco->fresh()->is_active)->toBeTrue();
});

it('aceita uma atualização vazia sem alterar o espaço (CA-03.3)', function () {
    $token = tokenDeAdmin($this);

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $token, [])
        ->assertOk()
        ->assertJsonPath('data.name', 'Sala Aurora');
});

it('sinaliza espaço inexistente com 404 no formato padrão (CA-03.3)', function (string $id) {
    $token = tokenDeAdmin($this);

    $resposta = enviarComToken($this, 'PATCH', "/api/spaces/{$id}", $token, ['name' => 'X'])->assertStatus(404);

    expect($resposta->json())->toBe(['message' => 'Recurso não encontrado.', 'code' => 'not_found']);
})->with([
    'id inexistente' => ['999999'],
]);

it('rejeita com 422 horários que não sejam texto e mantém o espaço inalterado (CA-03.3)', function (array $corpo) {
    $token = tokenDeAdmin($this);

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $token, $corpo)->assertStatus(422);

    expect($this->espaco->fresh()->only(['opening_time', 'closing_time']))->toBe(['opening_time' => '08:00', 'closing_time' => '18:00']);
})->with(function () {
    $valores = ['array' => ['08:00'], 'objeto' => ['h' => 8], 'inteiro' => 800, 'decimal' => 8.5, 'booleano' => true, 'array vazio' => [], 'nulo' => null];
    foreach (['opening_time', 'closing_time'] as $campo) {
        foreach ($valores as $rotulo => $valor) {
            yield "{$campo} como {$rotulo}" => [[$campo => $valor]];
        }
    }
    yield 'ambos como array' => [['opening_time' => ['08:00'], 'closing_time' => ['18:00']]];
    yield 'abertura array e fechamento válido' => [['opening_time' => ['08:00'], 'closing_time' => '18:00']];
    yield 'abertura válida e fechamento array' => [['opening_time' => '08:00', 'closing_time' => ['18:00']]];
});

it('atualiza um espaço existente cujo identificador válido tem 19 dígitos (CA-03.3)', function () {
    $grande = Space::factory()->create(['id' => '9223372036854775000', 'name' => 'Sala Enorme']);
    $token = tokenDeAdmin($this);

    enviarComToken($this, 'PATCH', '/api/spaces/9223372036854775000', $token, ['name' => 'Sala Renomeada'])
        ->assertOk()
        ->assertJsonPath('data.id', 9223372036854775000)
        ->assertJsonPath('data.name', 'Sala Renomeada');

    expect($grande->fresh()->name)->toBe('Sala Renomeada');
});

it('aceita o maior identificador de bigint e responde 404 quando ele não existe (CA-03.3)', function () {
    $token = tokenDeAdmin($this);

    enviarComToken($this, 'PATCH', '/api/spaces/9223372036854775807', $token, ['name' => 'X'])->assertStatus(404);

    Space::factory()->create(['id' => '9223372036854775807']);

    enviarComToken($this, 'PATCH', '/api/spaces/9223372036854775807', $token, ['name' => 'Último'])->assertOk();
});

it('responde 404, e nunca 500, para identificador acima do limite de bigint, zero ou malformado (CA-03.3)', function (string $id) {
    $token = tokenDeAdmin($this);

    $resposta = enviarComToken($this, 'PATCH', "/api/spaces/{$id}", $token, ['name' => 'X'])->assertStatus(404);

    expect($resposta->json())->toBe(['message' => 'Recurso não encontrado.', 'code' => 'not_found']);
})->with([
    'um acima do limite' => ['9223372036854775808'],
    'vinte dígitos' => ['10000000000000000000'],
    'muito acima' => ['99999999999999999999999999'],
    'zero' => ['0'],
    'zeros à esquerda e zero' => ['0000'],
    'negativo' => ['-1'],
    'decimal' => ['1.5'],
    'notação científica' => ['1e3'],
    'texto' => ['abc'],
]);

it('rejeita valores inválidos com 422 e mantém o espaço inalterado (CA-03.3)', function (array $corpo, string $campo) {
    $token = tokenDeAdmin($this);

    $resposta = enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $token, $corpo)->assertStatus(422);

    expect($resposta->json('errors'))->toHaveKey($campo)
        ->and($this->espaco->fresh()->only(['name', 'description', 'capacity', 'opening_time', 'closing_time', 'is_active']))
        ->toBe(['name' => 'Sala Aurora', 'description' => 'Original', 'capacity' => 8, 'opening_time' => '08:00', 'closing_time' => '18:00', 'is_active' => true]);
})->with([
    'nome vazio' => [['name' => ''], 'name'],
    'nome nulo' => [['name' => null], 'name'],
    'nome com caractere nulo' => [['name' => "a\0b"], 'name'],
    'capacidade zero' => [['capacity' => 0], 'capacity'],
    'capacidade decimal' => [['capacity' => 1.5], 'capacity'],
    'capacidade texto' => [['capacity' => 'muitas'], 'capacity'],
    'capacidade acima do limite' => [['capacity' => 2147483648], 'capacity'],
    'horário malformado' => [['opening_time' => '8h'], 'opening_time'],
    'is_active em texto' => [['is_active' => 'false'], 'is_active'],
    'is_active numérico' => [['is_active' => 0], 'is_active'],
    'is_active nulo' => [['is_active' => null], 'is_active'],
    'abertura e fechamento invertidos no mesmo pedido' => [['opening_time' => '18:00', 'closing_time' => '08:00'], 'closing_time'],
    'abertura posterior ao fechamento atual' => [['opening_time' => '19:00'], 'closing_time'],
    'fechamento anterior à abertura atual' => [['closing_time' => '07:00'], 'closing_time'],
]);

it('nega a edição a usuário comum com 403 e não altera o espaço (CA-03.4, RN-12)', function () {
    $token = tokenDeUsuario($this);

    $resposta = enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $token, ['name' => 'Invadida', 'is_active' => false])->assertStatus(403);

    expect($resposta->json())->toBe(['message' => 'Acesso não permitido.', 'code' => 'forbidden'])
        ->and($this->espaco->fresh()->name)->toBe('Sala Aurora')
        ->and($this->espaco->fresh()->is_active)->toBeTrue();
});

it('nega a edição sem token com 401 (CA-03.4, RN-01)', function () {
    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", null, ['name' => 'X'])->assertStatus(401);

    expect($this->espaco->fresh()->name)->toBe('Sala Aurora');
});

it('não expõe nenhuma rota de exclusão de espaços (FR-019)', function () {
    $token = tokenDeAdmin($this);

    enviarComToken($this, 'DELETE', "/api/spaces/{$this->espaco->id}", $token)->assertStatus(405);

    expect(Space::query()->count())->toBe(1);
});
