<?php

use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Carbon;

/*
| US-07 — Listar e consultar minhas reservas (GET /api/reservations e GET /api/reservations/{reservation}).
| Rastreabilidade: CA-07.1 a CA-07.4, CA-03.5 (histórico pelo endpoint) e RN-10. Tokens Sanctum reais; reservas por factory.
*/

beforeEach(function () {
    Carbon::setTestNow('2027-01-18T12:00:00Z');
    $this->espaco = Space::factory()->create(['opening_time' => '00:00', 'closing_time' => '23:59']);
    $this->ana = User::factory()->create(['email' => 'ana@example.test']);
    $this->bruno = User::factory()->create(['email' => 'bruno@example.test']);
    $this->token = emitirToken($this, 'ana@example.test');
});

afterEach(function () {
    Carbon::setTestNow();
});

function minhas($teste, ?string $token, string $consulta = '')
{
    return chamarComToken($teste, 'GET', "/api/reservations{$consulta}", $token);
}

function detalhe($teste, ?string $token, int|string $id)
{
    return chamarComToken($teste, 'GET', "/api/reservations/{$id}", $token);
}

it('lista exclusivamente as reservas do usuário, confirmadas e canceladas, futuras e passadas (CA-07.1, RN-10)', function () {
    $futura = reservaExistente($this->espaco, '10:00', '11:00', '2027-01-25', usuario: $this->ana);
    $passada = reservaExistente($this->espaco, '10:00', '11:00', '2027-01-10', usuario: $this->ana);
    $cancelada = reservaExistente($this->espaco, '12:00', '13:00', '2027-01-26', cancelada: true, usuario: $this->ana);
    reservaExistente($this->espaco, '14:00', '15:00', '2027-01-25', usuario: $this->bruno);

    $resposta = minhas($this, $this->token)->assertOk();

    expect(collect($resposta->json('data'))->pluck('id')->all())->toBe([$cancelada->id, $futura->id, $passada->id])
        ->and(collect($resposta->json('data'))->pluck('status')->all())->toBe(['cancelled', 'confirmed', 'confirmed'])
        ->and($resposta->json('meta.total'))->toBe(3);
});

it('o administrador também lista somente as próprias reservas (CA-07.1)', function () {
    $tokenAdmin = tokenDeAdmin($this);
    $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();
    $propria = reservaExistente($this->espaco, '10:00', '11:00', '2027-01-25', usuario: $admin);
    reservaExistente($this->espaco, '12:00', '13:00', '2027-01-25', usuario: $this->ana);
    reservaExistente($this->espaco, '14:00', '15:00', '2027-01-25', cancelada: true, usuario: $this->bruno);

    $resposta = minhas($this, $tokenAdmin)->assertOk();

    expect(collect($resposta->json('data'))->pluck('id')->all())->toBe([$propria->id]);
});

it('ignora parâmetros que tentem escolher outro proprietário (CA-07.1)', function () {
    $minha = reservaExistente($this->espaco, '10:00', '11:00', '2027-01-25', usuario: $this->ana);
    reservaExistente($this->espaco, '12:00', '13:00', '2027-01-25', usuario: $this->bruno);

    $resposta = minhas($this, $this->token, "?user_id={$this->bruno->id}&owner_id={$this->bruno->id}")->assertOk();

    expect(collect($resposta->json('data'))->pluck('id')->all())->toBe([$minha->id]);
});

it('ordena por início decrescente e desempata por id decrescente (CA-07.1)', function () {
    $a = reservaExistente($this->espaco, '10:00', '11:00', '2027-01-25', cancelada: true, usuario: $this->ana);
    $b = reservaExistente($this->espaco, '10:00', '11:00', '2027-01-25', cancelada: true, usuario: $this->ana);
    $c = reservaExistente($this->espaco, '09:00', '10:00', '2027-01-25', usuario: $this->ana);
    $d = reservaExistente($this->espaco, '09:00', '10:00', '2027-02-01', usuario: $this->ana);

    $resposta = minhas($this, $this->token)->assertOk();

    expect(collect($resposta->json('data'))->pluck('id')->all())->toBe([$d->id, $b->id, $a->id, $c->id]);
});

it('pagina com page e per_page e informa meta no contrato (CA-07.1)', function () {
    foreach (range(1, 7) as $dia) {
        reservaExistente($this->espaco, '10:00', '11:00', '2027-02-0'.$dia, usuario: $this->ana);
    }

    $pagina2 = minhas($this, $this->token, '?page=2&per_page=3')->assertOk();
    $pagina3 = minhas($this, $this->token, '?page=3&per_page=3')->assertOk();

    expect(array_keys($pagina2->json()))->toBe(['data', 'meta'])
        ->and($pagina2->json('meta'))->toBe(['current_page' => 2, 'per_page' => 3, 'total' => 7, 'last_page' => 3])
        ->and($pagina2->json('data'))->toHaveCount(3)
        ->and($pagina3->json('data'))->toHaveCount(1)
        ->and(substr($pagina2->json('data.0.starts_at'), 0, 10))->toBe('2027-02-04')
        ->and(substr($pagina3->json('data.0.starts_at'), 0, 10))->toBe('2027-02-01');
});

it('usa 15 por página por padrão e aceita o máximo de 100 (CA-07.1)', function () {
    Reservation::factory()->count(20)->for($this->ana)->for($this->espaco)->cancelled()->create();

    $padrao = minhas($this, $this->token)->assertOk();
    $maximo = minhas($this, $this->token, '?per_page=100')->assertOk();

    expect($padrao->json('data'))->toHaveCount(15)
        ->and($padrao->json('meta'))->toBe(['current_page' => 1, 'per_page' => 15, 'total' => 20, 'last_page' => 2])
        ->and($maximo->json('data'))->toHaveCount(20)
        ->and($maximo->json('meta.per_page'))->toBe(100);
});

it('rejeita paginação inválida com 422 e o campo correspondente (CA-07.1)', function (string $consulta, string $campo) {
    $resposta = minhas($this, $this->token, $consulta)->assertStatus(422);

    expect($resposta->json('code'))->toBe('validation_failed')
        ->and($resposta->json('errors'))->toHaveKey($campo);
})->with([
    'page zero' => ['?page=0', 'page'],
    'page negativo' => ['?page=-1', 'page'],
    'page texto' => ['?page=abc', 'page'],
    'page decimal' => ['?page=1.5', 'page'],
    'page vetor' => ['?page[]=1', 'page'],
    'page gigante' => ['?page=99999999999999999999', 'page'],
    'per_page zero' => ['?per_page=0', 'per_page'],
    'per_page acima do máximo' => ['?per_page=101', 'per_page'],
    'per_page texto' => ['?per_page=muitos', 'per_page'],
    'per_page vetor' => ['?per_page[]=5', 'per_page'],
]);

it('aceita o maior page permitido (2147483647) com per_page 100 e devolve lista vazia, sem erro (CA-07.1, CA-07.4)', function () {
    reservaExistente($this->espaco, '10:00', '11:00', '2027-01-25', usuario: $this->ana);

    $resposta = minhas($this, $this->token, '?page=2147483647&per_page=100')->assertOk();

    expect($resposta->json('data'))->toBe([])
        ->and($resposta->json('meta.current_page'))->toBe(2147483647)
        ->and($resposta->json('meta.per_page'))->toBe(100)
        ->and($resposta->json('meta.total'))->toBe(1);
});

it('rejeita page acima do máximo (2147483648) com 422 no campo page (CA-07.1)', function () {
    $resposta = minhas($this, $this->token, '?page=2147483648')->assertStatus(422);

    expect($resposta->json('code'))->toBe('validation_failed')
        ->and($resposta->json('errors'))->toHaveKey('page');
});

it('a lista vazia é uma resposta válida (CA-07.4)', function () {
    reservaExistente($this->espaco, '10:00', '11:00', '2027-01-25', usuario: $this->bruno);

    $resposta = minhas($this, $this->token)->assertOk();

    expect($resposta->json('data'))->toBe([])
        ->and($resposta->json('meta.total'))->toBe(0);
});

it('uma página além da última devolve lista vazia com 200 (CA-07.4)', function () {
    reservaExistente($this->espaco, '10:00', '11:00', '2027-01-25', usuario: $this->ana);

    $resposta = minhas($this, $this->token, '?page=5')->assertOk();

    expect($resposta->json('data'))->toBe([])
        ->and($resposta->json('meta.total'))->toBe(1);
});

it('detalha reserva própria no contrato, com instantes em -03:00 (CA-07.2)', function () {
    $reserva = reservaExistente($this->espaco, '10:00', '11:00', '2027-01-25', usuario: $this->ana);

    $resposta = detalhe($this, $this->token, $reserva->id)->assertOk();

    expect($resposta->json('data'))->toMatchArray([
        'id' => $reserva->id,
        'space' => ['id' => $this->espaco->id, 'name' => $this->espaco->name],
        'starts_at' => '2027-01-25T10:00:00-03:00',
        'ends_at' => '2027-01-25T11:00:00-03:00',
        'status' => 'confirmed',
        'cancelled_at' => null,
    ])->and(array_keys($resposta->json('data')))->toBe(['id', 'space', 'starts_at', 'ends_at', 'status', 'created_at', 'cancelled_at']);
});

it('detalha reserva própria cancelada, com o momento do cancelamento (CA-07.2, RN-10)', function () {
    $reserva = reservaExistente($this->espaco, '10:00', '11:00', '2027-01-25', cancelada: true, usuario: $this->ana);

    $resposta = detalhe($this, $this->token, $reserva->id)->assertOk();

    expect($resposta->json('data.status'))->toBe('cancelled')
        ->and($resposta->json('data.cancelled_at'))->toBe('2027-01-18T09:00:00-03:00');
});

it('o administrador detalha as próprias reservas (CA-07.2)', function () {
    $tokenAdmin = tokenDeAdmin($this);
    $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();
    $reserva = reservaExistente($this->espaco, '10:00', '11:00', '2027-01-25', usuario: $admin);

    detalhe($this, $tokenAdmin, $reserva->id)->assertOk()->assertJsonPath('data.id', $reserva->id);
});

it('nega com 403 a reserva de outro responsável, a usuário comum e a administrador (CA-07.3)', function () {
    $doBruno = reservaExistente($this->espaco, '10:00', '11:00', '2027-01-25', usuario: $this->bruno);
    $canceladaDoBruno = reservaExistente($this->espaco, '12:00', '13:00', '2027-01-25', cancelada: true, usuario: $this->bruno);

    foreach ([$this->token, tokenDeAdmin($this)] as $token) {
        foreach ([$doBruno, $canceladaDoBruno] as $reserva) {
            $resposta = detalhe($this, $token, $reserva->id)->assertForbidden();

            expect($resposta->json('code'))->toBe('forbidden')
                ->and($resposta->getContent())->not->toContain('bruno')->not->toContain('2027-01-25');
        }
    }
});

it('responde 404 padronizado para reserva inexistente (CA-07.4)', function () {
    $resposta = detalhe($this, $this->token, 999999)->assertNotFound();

    expect($resposta->json('code'))->toBe('not_found')
        ->and($resposta->json())->toHaveKeys(['message', 'code']);
});

it('responde 404 para identificadores fora do intervalo de bigint ou não numéricos (CA-07.4)', function (string $id) {
    detalhe($this, $this->token, $id)->assertNotFound()->assertJsonPath('code', 'not_found');
})->with([
    'zero' => ['0'],
    'maior que bigint' => ['9223372036854775808'],
    'muito grande' => ['99999999999999999999999999'],
    'texto' => ['abc'],
    'negativo' => ['-1'],
    'maior bigint válido' => ['9223372036854775807'],
]);

it('o histórico permanece consultável na lista e no detalhe depois que o espaço é desativado (CA-03.5, RN-10)', function () {
    $futura = reservaExistente($this->espaco, '10:00', '11:00', '2027-01-25', usuario: $this->ana);
    $cancelada = reservaExistente($this->espaco, '12:00', '13:00', '2027-01-26', cancelada: true, usuario: $this->ana);

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", tokenDeAdmin($this), ['is_active' => false])->assertOk();
    expect($this->espaco->fresh()->is_active)->toBeFalse();

    $lista = minhas($this, $this->token)->assertOk();

    expect(collect($lista->json('data'))->pluck('id')->all())->toBe([$cancelada->id, $futura->id])
        ->and($lista->json('data.0.space.id'))->toBe($this->espaco->id);

    detalhe($this, $this->token, $futura->id)->assertOk()->assertJsonPath('data.status', 'confirmed');
    detalhe($this, $this->token, $cancelada->id)->assertOk()->assertJsonPath('data.status', 'cancelled');
});

it('carrega o espaço de forma antecipada, sem uma consulta por reserva (CA-07.1)', function () {
    $consultas = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        minhas($this, $this->token)->assertOk();

        return count(DB::getQueryLog());
    };

    minhas($this, $this->token)->assertOk(); // aquece: a primeira chamada grava o último uso do token

    Reservation::factory()->count(2)->for($this->ana)->cancelled()->create();
    $com2 = $consultas();

    Reservation::factory()->count(10)->for($this->ana)->cancelled()->create();
    $com12 = $consultas();

    expect($com12)->toBe($com2);
});

it('exige autenticação nas duas rotas, com 401 padronizado (CA-07.1)', function () {
    minhas($this, null)->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
    detalhe($this, null, 1)->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
    minhas($this, '999|invalido')->assertUnauthorized();
    detalhe($this, '999|invalido', 1)->assertUnauthorized();
});

it('as consultas não alteram reservas (CA-07.1, CA-07.2)', function () {
    $reserva = reservaExistente($this->espaco, '10:00', '11:00', '2027-01-25', usuario: $this->ana);
    $antes = DB::table('reservations')->get()->map(fn ($l) => (array) $l)->all();

    minhas($this, $this->token)->assertOk();
    detalhe($this, $this->token, $reserva->id)->assertOk();

    expect(DB::table('reservations')->get()->map(fn ($l) => (array) $l)->all())->toBe($antes);
});
