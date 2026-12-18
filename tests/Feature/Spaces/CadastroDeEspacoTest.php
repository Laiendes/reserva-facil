<?php

use App\Models\Space;
use App\Repositories\SpaceRepository;

/*
| US-03 — Cadastro de espaços (POST /api/spaces). Rastreabilidade: CA-03.1, CA-03.2, CA-03.4 e RN-12.
| Autorização verificada com tokens Sanctum reais.
*/

function dadosDeEspaco(array $sobrescrever = []): array
{
    return array_merge([
        'name' => 'Sala Aurora',
        'description' => 'Sala de reuniões com projetor',
        'capacity' => 8,
        'opening_time' => '08:00',
        'closing_time' => '18:00',
    ], $sobrescrever);
}

it('permite ao administrador cadastrar um espaço com descrição, que nasce ativo (CA-03.1)', function () {
    $token = tokenDeAdmin($this);

    $resposta = enviarComToken($this, 'POST', '/api/spaces', $token, dadosDeEspaco())->assertCreated();

    expect($resposta->json('data'))->toHaveKeys(['id', 'name', 'description', 'capacity', 'opening_time', 'closing_time', 'is_active'])
        ->and($resposta->json('data.name'))->toBe('Sala Aurora')
        ->and($resposta->json('data.capacity'))->toBe(8)
        ->and($resposta->json('data.opening_time'))->toBe('08:00')
        ->and($resposta->json('data.closing_time'))->toBe('18:00')
        ->and($resposta->json('data.is_active'))->toBeTrue();

    expect(Space::query()->count())->toBe(1)
        ->and(Space::query()->first()->is_active)->toBeTrue();
});

it('aceita o cadastro sem descrição ou com descrição nula (CA-03.1)', function (array $alteracao) {
    $token = tokenDeAdmin($this);
    $dados = array_merge(dadosDeEspaco(), $alteracao);
    if (($alteracao['description'] ?? '') === '__remover__') {
        unset($dados['description']);
    }

    $resposta = enviarComToken($this, 'POST', '/api/spaces', $token, $dados)->assertCreated();

    expect($resposta->json('data.description'))->toBeNull()
        ->and($resposta->json('data.is_active'))->toBeTrue();
})->with([
    'sem a chave description' => [['description' => '__remover__']],
    'description nula' => [['description' => null]],
]);

it('sempre cria o espaço ativo, ignorando is_active enviado no cadastro (CA-03.1)', function () {
    $token = tokenDeAdmin($this);

    $resposta = enviarComToken($this, 'POST', '/api/spaces', $token, dadosDeEspaco(['is_active' => false]))->assertCreated();

    expect($resposta->json('data.is_active'))->toBeTrue();
});

it('rejeita dados ausentes ou inválidos sem criar nenhum espaço (CA-03.2)', function (array $alteracao, string $campo) {
    $token = tokenDeAdmin($this);
    $dados = array_merge(dadosDeEspaco(), $alteracao);
    foreach ($alteracao as $chave => $valor) {
        if ($valor === '__remover__') {
            unset($dados[$chave]);
        }
    }

    $resposta = enviarComToken($this, 'POST', '/api/spaces', $token, $dados)->assertStatus(422);

    expect($resposta->json('code'))->toBe('validation_failed')
        ->and($resposta->json('errors'))->toHaveKey($campo)
        ->and(Space::query()->count())->toBe(0);
})->with([
    'nome ausente' => [['name' => '__remover__'], 'name'],
    'nome vazio' => [['name' => ''], 'name'],
    'nome com mais de 255 caracteres' => [['name' => str_repeat('a', 256)], 'name'],
    'nome com caractere nulo' => [['name' => "Sala\0X"], 'name'],
    'nome como array' => [['name' => ['Sala']], 'name'],
    'descrição com caractere nulo' => [['description' => "te\0xto"], 'description'],
    'descrição como array' => [['description' => ['x']], 'description'],
    'capacidade ausente' => [['capacity' => '__remover__'], 'capacity'],
    'capacidade zero' => [['capacity' => 0], 'capacity'],
    'capacidade negativa' => [['capacity' => -3], 'capacity'],
    'capacidade decimal' => [['capacity' => 2.5], 'capacity'],
    'capacidade texto' => [['capacity' => 'abc'], 'capacity'],
    'capacidade numérica em texto' => [['capacity' => '8'], 'capacity'],
    'capacidade acima do limite do banco' => [['capacity' => 2147483648], 'capacity'],
    'capacidade nula' => [['capacity' => null], 'capacity'],
    'abertura ausente' => [['opening_time' => '__remover__'], 'opening_time'],
    'fechamento ausente' => [['closing_time' => '__remover__'], 'closing_time'],
    'abertura igual ao fechamento' => [['opening_time' => '10:00', 'closing_time' => '10:00'], 'closing_time'],
    'abertura posterior ao fechamento' => [['opening_time' => '18:00', 'closing_time' => '08:00'], 'closing_time'],
    'horário malformado (sem zero à esquerda)' => [['opening_time' => '8:00'], 'opening_time'],
    'horário malformado (25:00)' => [['closing_time' => '25:00'], 'closing_time'],
    'horário malformado (24:00)' => [['closing_time' => '24:00'], 'closing_time'],
    'horário malformado (texto)' => [['opening_time' => 'abc'], 'opening_time'],
    'horário com segundos' => [['opening_time' => '08:00:00'], 'opening_time'],
    'horário nulo' => [['closing_time' => null], 'closing_time'],
]);

it('aceita capacidade 1 e o maior horário possível do dia (CA-03.1)', function () {
    $token = tokenDeAdmin($this);

    enviarComToken($this, 'POST', '/api/spaces', $token, dadosDeEspaco(['capacity' => 1, 'opening_time' => '00:00', 'closing_time' => '23:59']))
        ->assertCreated();
});

it('nega o cadastro a usuário comum com 403 e não cria espaço (CA-03.4, RN-12)', function () {
    $token = tokenDeUsuario($this);

    $resposta = enviarComToken($this, 'POST', '/api/spaces', $token, dadosDeEspaco())->assertStatus(403);

    expect($resposta->json())->toBe(['message' => 'Acesso não permitido.', 'code' => 'forbidden'])
        ->and(Space::query()->count())->toBe(0);
});

it('nega o cadastro sem token com 401 e não cria espaço (CA-03.4, RN-01)', function () {
    $resposta = enviarComToken($this, 'POST', '/api/spaces', null, dadosDeEspaco())->assertStatus(401);

    expect($resposta->json())->toBe(['message' => 'Não autenticado.', 'code' => 'unauthenticated'])
        ->and(Space::query()->count())->toBe(0);
});

it('rejeita a capacidade escrita como decimal no JSON, mesmo com valor inteiro (2.0) (CA-03.2)', function () {
    $token = tokenDeAdmin($this);
    app('auth')->forgetGuards();

    $corpo = '{"name":"Sala","capacity":2.0,"opening_time":"08:00","closing_time":"18:00"}';

    $this->call('POST', '/api/spaces', [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => "Bearer {$token}",
    ], $corpo)->assertStatus(422)->assertJsonValidationErrors('capacity');

    expect(Space::query()->count())->toBe(0);
});

it('rejeita com 422 horários que não sejam texto, sem criar espaço (CA-03.2)', function (string $campo, mixed $valor) {
    $token = tokenDeAdmin($this);

    $resposta = enviarComToken($this, 'POST', '/api/spaces', $token, dadosDeEspaco([$campo => $valor]))->assertStatus(422);

    expect($resposta->json('errors'))->toHaveKey($campo)
        ->and(Space::query()->count())->toBe(0);
})->with(function () {
    $valores = ['array' => ['08:00'], 'objeto' => ['h' => 8], 'inteiro' => 800, 'decimal' => 8.5, 'booleano verdadeiro' => true, 'booleano falso' => false, 'array vazio' => []];
    foreach (['opening_time', 'closing_time'] as $campo) {
        foreach ($valores as $rotulo => $valor) {
            yield "{$campo} como {$rotulo}" => [$campo, $valor];
        }
    }
});

it('rejeita com 422 horários não-texto em ambos os campos ao mesmo tempo (CA-03.2)', function () {
    $token = tokenDeAdmin($this);

    enviarComToken($this, 'POST', '/api/spaces', $token, dadosDeEspaco(['opening_time' => ['08:00'], 'closing_time' => ['18:00']]))
        ->assertStatus(422)
        ->assertJsonValidationErrors(['opening_time', 'closing_time']);
});

it('garante no Repository que o espaço criado é ativo, mesmo se is_active=false for informado (CA-03.1)', function () {
    $espaco = app(SpaceRepository::class)->create(dadosDeEspaco() + ['is_active' => false]);

    expect($espaco->is_active)->toBeTrue()
        ->and(Space::query()->findOrFail($espaco->id)->is_active)->toBeTrue();
});
