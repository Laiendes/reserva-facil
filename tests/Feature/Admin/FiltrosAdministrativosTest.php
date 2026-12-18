<?php

use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Support\Carbon;

/*
| US-09 — Filtros da listagem administrativa. Rastreabilidade: CA-09.2 e CA-09.3.
| Período inclusivo em calendário local (America/Fortaleza) → [início de from, início do dia seguinte a to) em UTC.
*/

beforeEach(function () {
    Carbon::setTestNow('2027-01-18T12:00:00Z');
    $this->aurora = Space::factory()->create(['name' => 'Sala Aurora', 'opening_time' => '00:00', 'closing_time' => '23:59']);
    $this->boreal = Space::factory()->create(['name' => 'Sala Boreal', 'opening_time' => '00:00', 'closing_time' => '23:59']);
    $this->ana = User::factory()->create(['email' => 'ana@example.test']);
    $this->token = tokenDeAdmin($this);
});

afterEach(function () {
    Carbon::setTestNow();
});

function filtrar($teste, string $consulta)
{
    return chamarComToken($teste, 'GET', "/api/admin/reservations{$consulta}", $teste->token);
}

function ids($resposta): array
{
    return collect($resposta->json('data'))->pluck('id')->sort()->values()->all();
}

function esperados(Reservation ...$reservas): array
{
    return collect($reservas)->pluck('id')->sort()->values()->all();
}

/** Quatro reservas distintas: espaço × dia × status. */
function cenario($teste): array
{
    return [
        'a' => reservaExistente($teste->aurora, '10:00', '11:00', '2027-01-20', usuario: $teste->ana),
        'b' => reservaExistente($teste->aurora, '10:00', '11:00', '2027-01-22', cancelada: true, usuario: $teste->ana),
        'c' => reservaExistente($teste->boreal, '10:00', '11:00', '2027-01-20', cancelada: true, usuario: $teste->ana),
        'd' => reservaExistente($teste->boreal, '10:00', '11:00', '2027-01-22', usuario: $teste->ana),
    ];
}

it('filtra por espaço (CA-09.2)', function () {
    $r = cenario($this);

    expect(ids(filtrar($this, "?space_id={$this->aurora->id}")->assertOk()))->toBe(esperados($r['a'], $r['b']))
        ->and(ids(filtrar($this, "?space_id={$this->boreal->id}")->assertOk()))->toBe(esperados($r['c'], $r['d']));
});

it('filtra por status (CA-09.2)', function () {
    $r = cenario($this);

    expect(ids(filtrar($this, '?status=confirmed')->assertOk()))->toBe(esperados($r['a'], $r['d']))
        ->and(ids(filtrar($this, '?status=cancelled')->assertOk()))->toBe(esperados($r['b'], $r['c']));
});

it('filtra por período, com as duas datas inclusivas (CA-09.2, CA-09.3)', function () {
    $r = cenario($this);

    expect(ids(filtrar($this, '?from=2027-01-20&to=2027-01-20')->assertOk()))->toBe(esperados($r['a'], $r['c']))
        ->and(ids(filtrar($this, '?from=2027-01-22&to=2027-01-22')->assertOk()))->toBe(esperados($r['b'], $r['d']))
        ->and(ids(filtrar($this, '?from=2027-01-20&to=2027-01-22')->assertOk()))->toBe(esperados(...array_values($r)))
        ->and(ids(filtrar($this, '?from=2027-01-21&to=2027-01-21')->assertOk()))->toBe([]);
});

it('combina espaço, período e status por E lógico (CA-09.2)', function () {
    $r = cenario($this);

    expect(ids(filtrar($this, "?space_id={$this->aurora->id}&status=confirmed")->assertOk()))->toBe(esperados($r['a']))
        ->and(ids(filtrar($this, "?space_id={$this->boreal->id}&from=2027-01-20&to=2027-01-20")->assertOk()))->toBe(esperados($r['c']))
        ->and(ids(filtrar($this, '?status=cancelled&from=2027-01-22&to=2027-01-22')->assertOk()))->toBe(esperados($r['b']))
        ->and(ids(filtrar($this, "?space_id={$this->aurora->id}&status=confirmed&from=2027-01-20&to=2027-01-22")->assertOk()))->toBe(esperados($r['a']))
        ->and(ids(filtrar($this, "?space_id={$this->aurora->id}&status=cancelled&from=2027-01-20&to=2027-01-20")->assertOk()))->toBe([]);
});

it('o período usa o dia local: reserva das 21:30 às 22:30 locais, que em UTC cai no dia seguinte (CA-09.3)', function () {
    $noite = reservaExistente($this->aurora, '21:30', '22:30', '2027-01-20', usuario: $this->ana);

    expect(ids(filtrar($this, '?from=2027-01-20&to=2027-01-20')->assertOk()))->toBe(esperados($noite))
        ->and(ids(filtrar($this, '?from=2027-01-21&to=2027-01-21')->assertOk()))->toBe([])
        ->and(ids(filtrar($this, '?from=2027-01-19&to=2027-01-19')->assertOk()))->toBe([]);
});

it('inclui reservas que intersectam o período e exclui o dia seguinte e o anterior, de forma exclusiva nas pontas (CA-09.3)', function () {
    $relogio = new BusinessClock;
    // Um espaço por reserva: a Exclusion Constraint proíbe sobreposição no mesmo espaço.
    $cria = fn (string $inicio, string $fim) => Reservation::factory()->for(Space::factory()->create())->for($this->ana)->create([
        'starts_at' => $relogio->atLocal(...explode(' ', $inicio)), 'ends_at' => $relogio->atLocal(...explode(' ', $fim)),
    ]);

    $atravessaAEntrada = $cria('2027-01-19 23:00', '2027-01-20 01:00'); // começa antes do período e entra nele
    $terminaNaMeiaNoite = $cria('2027-01-19 22:00', '2027-01-20 00:00'); // termina exatamente no início de 20/01
    $comecaNaMeiaNoite = $cria('2027-01-21 00:00', '2027-01-21 02:00');  // começa exatamente no fim exclusivo de 20/01
    $atravessaASaida = $cria('2027-01-20 23:00', '2027-01-21 01:00');   // começa no período e sai dele

    $dia20 = ids(filtrar($this, '?from=2027-01-20&to=2027-01-20')->assertOk());

    expect($dia20)->toBe(esperados($atravessaAEntrada, $atravessaASaida))
        ->and($dia20)->not->toContain($terminaNaMeiaNoite->id)
        ->and($dia20)->not->toContain($comecaNaMeiaNoite->id)
        ->and(ids(filtrar($this, '?from=2027-01-19&to=2027-01-19')->assertOk()))->toBe(esperados($atravessaAEntrada, $terminaNaMeiaNoite))
        ->and(ids(filtrar($this, '?from=2027-01-21&to=2027-01-21')->assertOk()))->toBe(esperados($atravessaASaida, $comecaNaMeiaNoite));
});

it('aceita períodos passados, pois a listagem administrativa inclui o histórico (CA-09.3)', function () {
    $antiga = reservaExistente($this->aurora, '10:00', '11:00', '2026-03-10', usuario: $this->ana);

    expect(ids(filtrar($this, '?from=2026-03-01&to=2026-03-31')->assertOk()))->toBe(esperados($antiga));
});

it('devolve lista vazia, com 200, quando nada corresponde aos filtros (CA-09.3)', function () {
    cenario($this);
    $outroEspaco = Space::factory()->create();

    $resposta = filtrar($this, "?space_id={$outroEspaco->id}")->assertOk();

    expect($resposta->json('data'))->toBe([])->and($resposta->json('meta.total'))->toBe(0);
});

it('mantém a paginação com filtros e informa o total filtrado (CA-09.2)', function () {
    foreach (range(1, 5) as $dia) {
        reservaExistente($this->aurora, '10:00', '11:00', '2027-02-0'.$dia, usuario: $this->ana);
    }
    reservaExistente($this->boreal, '10:00', '11:00', '2027-02-01', usuario: $this->ana);

    $resposta = filtrar($this, "?space_id={$this->aurora->id}&per_page=2&page=3")->assertOk();

    expect($resposta->json('meta'))->toBe(['current_page' => 3, 'per_page' => 2, 'total' => 5, 'last_page' => 3])
        ->and($resposta->json('data'))->toHaveCount(1);
});

it('rejeita filtros inválidos com 422 no campo correspondente (CA-09.3)', function (string $consulta, string $campo) {
    $resposta = filtrar($this, $consulta)->assertStatus(422);

    expect($resposta->json('code'))->toBe('validation_failed')
        ->and($resposta->json('errors'))->toHaveKey($campo);
})->with([
    'só from' => ['?from=2027-01-20', 'to'],
    'só to' => ['?to=2027-01-20', 'from'],
    'from vazio com to' => ['?from=&to=2027-01-20', 'from'],
    'datas invertidas' => ['?from=2027-01-22&to=2027-01-20', 'to'],
    'from inexistente' => ['?from=2027-02-30&to=2027-03-01', 'from'],
    'to inexistente' => ['?from=2027-01-01&to=2027-13-01', 'to'],
    'formato brasileiro' => ['?from=20/01/2027&to=22/01/2027', 'from'],
    'sem zeros' => ['?from=2027-1-20&to=2027-1-22', 'from'],
    'com horário' => ['?from=2027-01-20T00:00:00-03:00&to=2027-01-22', 'from'],
    'texto' => ['?from=hoje&to=amanha', 'from'],
    'from vetor' => ['?from[]=2027-01-20&to=2027-01-22', 'from'],
    'from com ano 0000' => ['?from=0000-01-01&to=2027-01-20', 'from'],
    'from e to com ano 0000' => ['?from=0000-01-01&to=0000-01-02', 'from'],
    'space_id inexistente' => ['?space_id=999999', 'space_id'],
    'space_id zero' => ['?space_id=0', 'space_id'],
    'space_id negativo' => ['?space_id=-1', 'space_id'],
    'space_id texto' => ['?space_id=abc', 'space_id'],
    'space_id decimal' => ['?space_id=1.5', 'space_id'],
    'space_id acima de bigint' => ['?space_id=9223372036854775808', 'space_id'],
    'space_id vetor' => ['?space_id[]=1', 'space_id'],
    'status inválido' => ['?status=pendente', 'status'],
    'status em maiúsculas' => ['?status=CONFIRMED', 'status'],
    'status vetor' => ['?status[]=confirmed', 'status'],
]);

it('aceita datas extremas válidas sem erro de servidor (CA-09.3)', function (string $consulta) {
    filtrar($this, $consulta)->assertOk();
})->with([
    'ano mínimo' => ['?from=0001-01-01&to=0001-01-02'],
    'ano 9999' => ['?from=9999-12-30&to=9999-12-31'],
    'intervalo enorme' => ['?from=0001-01-01&to=9999-12-31'],
]);

it('rejeita o ano 0000 nos dois campos, com erro identificado em cada um, sem erro de servidor (CA-09.3)', function () {
    $resposta = filtrar($this, '?from=0000-01-01&to=0000-01-02')->assertStatus(422);

    expect($resposta->json('errors'))->toHaveKeys(['from', 'to']);

    $soTo = filtrar($this, '?from=2027-01-20&to=0000-01-02')->assertStatus(422);

    expect($soTo->json('errors'))->toHaveKey('to');
});

it('espaço inativo pode ser filtrado: o histórico é preservado (CA-09.2)', function () {
    $inativo = Space::factory()->inactive()->create(['opening_time' => '00:00', 'closing_time' => '23:59']);
    $reserva = reservaExistente($inativo, '10:00', '11:00', '2027-01-25', usuario: $this->ana);

    expect(ids(filtrar($this, "?space_id={$inativo->id}")->assertOk()))->toBe(esperados($reserva));
});

it('envia os limites do período à consulta como texto UTC com offset e microssegundos (decisão da Fase 3)', function () {
    DB::flushQueryLog();
    DB::enableQueryLog();
    filtrar($this, '?from=2027-01-20&to=2027-01-20')->assertOk();

    $ligacoes = collect(DB::getQueryLog())
        ->filter(fn ($q) => str_contains(strtolower($q['query']), 'from "reservations"') && str_contains($q['query'], '"starts_at" <'))
        ->flatMap(fn ($q) => $q['bindings'])->all();

    expect($ligacoes)->toContain('2027-01-21 03:00:00.000000+00:00')->toContain('2027-01-20 03:00:00.000000+00:00');
});
