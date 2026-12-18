<?php

use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use App\Services\ReservationService;
use App\Support\BusinessClock;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/*
| US-06 — Validações temporais da reserva. Rastreabilidade: CA-06.3, RN-03, RN-04, RN-05 e RN-11.
| Tempo congelado em 2027-01-18 09:00 (America/Fortaleza), exceto onde o relógio real é exigido.
*/

beforeEach(function () {
    Carbon::setTestNow('2027-01-18T12:00:00Z');
    $this->espaco = Space::factory()->create(['opening_time' => '08:00', 'closing_time' => '18:00']);
    $this->token = tokenDeUsuario($this);
});

afterEach(function () {
    Carbon::setTestNow();
});

function reservar(TestCase $teste, string $token, array $corpo): TestResponse
{
    return enviarComToken($teste, 'POST', '/api/reservations', $token, $corpo);
}

it('rejeita a reserva sem criar registro e informa o campo inválido (CA-06.3)', function (string $inicio, string $fim, string $campo) {
    $corpo = ['space_id' => $this->espaco->id, 'starts_at' => $inicio, 'ends_at' => $fim];

    $resposta = reservar($this, $this->token, $corpo)->assertStatus(422);

    expect($resposta->json('code'))->toBe('validation_failed')
        ->and($resposta->json('errors'))->toHaveKey($campo)
        ->and(Reservation::query()->count())->toBe(0);
})->with([
    'início no passado (ontem)' => ['2027-01-17T10:00:00-03:00', '2027-01-17T11:00:00-03:00', 'starts_at'],
    'início no passado (hoje, antes de agora)' => ['2027-01-18T08:00:00-03:00', '2027-01-18T09:30:00-03:00', 'starts_at'],
    'início um minuto antes de agora' => ['2027-01-18T08:59:00-03:00', '2027-01-18T10:00:00-03:00', 'starts_at'],
    'fim igual ao início' => ['2027-01-20T10:00:00-03:00', '2027-01-20T10:00:00-03:00', 'ends_at'],
    'fim anterior ao início' => ['2027-01-20T11:00:00-03:00', '2027-01-20T10:00:00-03:00', 'ends_at'],
    'dias locais diferentes' => ['2027-01-20T17:00:00-03:00', '2027-01-21T09:00:00-03:00', 'ends_at'],
    'dias locais diferentes (17:00 até 08:00 do dia seguinte)' => ['2027-01-20T17:00:00-03:00', '2027-01-21T08:00:00-03:00', 'ends_at'],
    'dias locais diferentes com o mesmo dia em UTC' => ['2027-01-21T02:00:00Z', '2027-01-21T04:00:00Z', 'ends_at'],
    'começa antes da abertura (07:59–09:00)' => ['2027-01-20T07:59:00-03:00', '2027-01-20T09:00:00-03:00', 'starts_at'],
    'termina depois do fechamento (17:00–18:01)' => ['2027-01-20T17:00:00-03:00', '2027-01-20T18:01:00-03:00', 'ends_at'],
    'inteiramente antes da abertura' => ['2027-01-20T05:00:00-03:00', '2027-01-20T06:00:00-03:00', 'starts_at'],
    'inteiramente depois do fechamento' => ['2027-01-20T19:00:00-03:00', '2027-01-20T20:00:00-03:00', 'ends_at'],
    'segundos diferentes de zero no início' => ['2027-01-20T10:00:30-03:00', '2027-01-20T11:00:00-03:00', 'starts_at'],
    'segundos diferentes de zero no fim' => ['2027-01-20T10:00:00-03:00', '2027-01-20T11:00:15-03:00', 'ends_at'],
    'fração de segundo no início' => ['2027-01-20T10:00:00.500-03:00', '2027-01-20T11:00:00-03:00', 'starts_at'],
    'offset ausente no início' => ['2027-01-20T10:00:00', '2027-01-20T11:00:00-03:00', 'starts_at'],
    'offset ausente no fim' => ['2027-01-20T10:00:00-03:00', '2027-01-20T11:00:00', 'ends_at'],
    'sem hora' => ['2027-01-20', '2027-01-20T11:00:00-03:00', 'starts_at'],
    'sem segundos' => ['2027-01-20T10:00-03:00', '2027-01-20T11:00:00-03:00', 'starts_at'],
    'data inexistente (30 de fevereiro)' => ['2027-02-30T10:00:00-03:00', '2027-02-30T11:00:00-03:00', 'starts_at'],
    'hora inexistente (25:00)' => ['2027-01-20T25:00:00-03:00', '2027-01-20T26:00:00-03:00', 'starts_at'],
    'texto livre' => ['amanhã às 10', '2027-01-20T11:00:00-03:00', 'starts_at'],
    'offset malformado' => ['2027-01-20T10:00:00-3', '2027-01-20T11:00:00-03:00', 'starts_at'],
]);

it('rejeita início no passado usando o relógio real, por RN-03 e não por RN-11 (CA-06.3, RN-03)', function () {
    Carbon::setTestNow(); // relógio real
    $relogio = new BusinessClock;
    $ontem = $relogio->toLocal($relogio->now())->subDay()->format('Y-m-d');
    $corpo = [
        'space_id' => Space::factory()->create(['opening_time' => '00:00', 'closing_time' => '23:59'])->id,
        'starts_at' => $relogio->atLocal($ontem, '10:00')->toIso8601String(),
        'ends_at' => $relogio->atLocal($ontem, '11:00')->toIso8601String(),
    ];

    $resposta = reservar($this, $this->token, $corpo)->assertStatus(422);

    // Intervalo inteiro no mesmo dia local anterior: só RN-03 pode rejeitar (início, e não fim, é o campo apontado).
    expect($resposta->json('errors'))->toHaveKey('starts_at')->not->toHaveKey('ends_at')
        ->and(Reservation::query()->count())->toBe(0);
});

it('aceita início exatamente no instante atual, no minuto cheio (RN-03)', function () {
    Carbon::setTestNow('2027-01-18T13:00:00Z'); // 10:00 locais, exatos

    reservar($this, $this->token, corpoDeReserva($this->espaco, '10:00', '11:00', '2027-01-18'))->assertCreated();
});

it('rejeita início no mesmo minuto quando o instante atual já passou dos segundos (RN-03)', function () {
    Carbon::setTestNow('2027-01-18T13:00:30Z'); // 10:00:30 locais

    reservar($this, $this->token, corpoDeReserva($this->espaco, '10:00', '11:00', '2027-01-18'))->assertStatus(422)->assertJsonValidationErrors('starts_at');
});

it('normaliza offsets diferentes de -03:00 e armazena em UTC, sem registrar reserva inválida (CA-06.3)', function (string $inicio, string $fim, string $inicioUtc) {
    $corpo = ['space_id' => $this->espaco->id, 'starts_at' => $inicio, 'ends_at' => $fim];

    $resposta = reservar($this, $this->token, $corpo)->assertCreated();

    $armazenado = DB::selectOne("select to_char(starts_at at time zone 'UTC', 'YYYY-MM-DD HH24:MI:SS') as inicio from reservations")->inicio;

    expect($resposta->json('data.starts_at'))->toBe('2027-01-20T10:00:00-03:00')
        ->and($armazenado)->toBe($inicioUtc);
})->with([
    'Z (UTC)' => ['2027-01-20T13:00:00Z', '2027-01-20T14:00:00Z', '2027-01-20 13:00:00'],
    '+00:00' => ['2027-01-20T13:00:00+00:00', '2027-01-20T14:00:00+00:00', '2027-01-20 13:00:00'],
    '+01:00' => ['2027-01-20T14:00:00+01:00', '2027-01-20T15:00:00+01:00', '2027-01-20 13:00:00'],
    '-05:00' => ['2027-01-20T08:00:00-05:00', '2027-01-20T09:00:00-05:00', '2027-01-20 13:00:00'],
    '+09:00' => ['2027-01-20T22:00:00+09:00', '2027-01-20T23:00:00+09:00', '2027-01-20 13:00:00'],
]);

it('usa o dia local, e não o dia em UTC, na virada de dia (CA-06.3, RN-11)', function () {
    $noite = Space::factory()->create(['opening_time' => '00:00', 'closing_time' => '23:59']);
    // 20:30–21:30 locais do dia 20 = 23:30Z do dia 20 até 00:30Z do dia 21: datas UTC diferentes, mesmo dia local.
    $corpo = ['space_id' => $noite->id, 'starts_at' => '2027-01-20T23:30:00Z', 'ends_at' => '2027-01-21T00:30:00Z'];

    $resposta = reservar($this, $this->token, $corpo)->assertCreated();

    expect($resposta->json('data.starts_at'))->toBe('2027-01-20T20:30:00-03:00')
        ->and($resposta->json('data.ends_at'))->toBe('2027-01-20T21:30:00-03:00');
});

it('aplica o funcionamento no horário local, e não em UTC (RN-05)', function () {
    // 08:00–09:00 locais = 11:00Z–12:00Z: dentro do funcionamento (08:00–18:00 locais), embora "11:00" UTC.
    $corpo = ['space_id' => $this->espaco->id, 'starts_at' => '2027-01-20T11:00:00Z', 'ends_at' => '2027-01-20T12:00:00Z'];

    reservar($this, $this->token, $corpo)->assertCreated();
});

it('aceita os extremos exatos do funcionamento (08:00 e 18:00) (RN-05)', function () {
    reservar($this, $this->token, corpoDeReserva($this->espaco, '08:00', '18:00'))->assertCreated();
});

it('rejeita no Service, antes da conversão, fração inferior ao microssegundo, sem criar reserva (CA-06.3, defesa em profundidade)', function (string $campo, string $inicio, string $fim) {
    $usuario = User::factory()->create();
    $dados = ['space_id' => $this->espaco->id, 'starts_at' => $inicio, 'ends_at' => $fim];

    try {
        app(ReservationService::class)->create($usuario, $dados);
        $this->fail('Era esperada uma ValidationException.');
    } catch (ValidationException $erro) {
        expect($erro->errors())->toHaveKey($campo);
    }

    expect(Reservation::query()->count())->toBe(0);
})->with([
    'início com 100 ns' => ['starts_at', '2027-01-20T10:00:00.0000001-03:00', '2027-01-20T11:00:00-03:00'],
    'fim com 100 ns' => ['ends_at', '2027-01-20T10:00:00-03:00', '2027-01-20T11:00:00.0000001-03:00'],
]);

it('aceita no Service fração composta apenas de zeros (CA-06.3)', function () {
    $usuario = User::factory()->create();

    $reserva = app(ReservationService::class)->create($usuario, [
        'space_id' => $this->espaco->id,
        'starts_at' => '2027-01-20T10:00:00.0000000-03:00',
        'ends_at' => '2027-01-20T11:00:00.000-03:00',
    ]);

    expect($reserva->exists)->toBeTrue();
});

it('o fim deve ser posterior ao início: igual ou anterior é rejeitado no campo ends_at, sem criar reserva (CA-06.3, RN-04)', function (string $inicio, string $fim) {
    $corpo = ['space_id' => $this->espaco->id, 'starts_at' => $inicio, 'ends_at' => $fim];

    $resposta = reservar($this, $this->token, $corpo)->assertStatus(422);

    expect($resposta->json('errors'))->toHaveKey('ends_at')
        ->and(Reservation::query()->count())->toBe(0);
})->with([
    'fim igual ao início' => ['2027-01-20T12:00:00-03:00', '2027-01-20T12:00:00-03:00'],
    'fim um minuto antes do início' => ['2027-01-20T12:00:00-03:00', '2027-01-20T11:59:00-03:00'],
    'fim muito antes do início' => ['2027-01-20T15:00:00-03:00', '2027-01-20T09:00:00-03:00'],
]);

it('o fim um minuto depois do início é o menor intervalo aceito (RN-04)', function () {
    $corpo = ['space_id' => $this->espaco->id, 'starts_at' => '2027-01-20T12:00:00-03:00', 'ends_at' => '2027-01-20T12:01:00-03:00'];

    reservar($this, $this->token, $corpo)->assertCreated();
});
