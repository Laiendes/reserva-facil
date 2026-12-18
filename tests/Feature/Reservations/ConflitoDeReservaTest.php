<?php

use App\Exceptions\Domain\ReservationConflictException;
use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use App\Repositories\ReservationRepository;
use App\Support\BusinessClock;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;

/*
| US-06 — Conflitos e adjacência, intervalos [início, fim). Rastreabilidade: CA-06.4, CA-06.5, RN-06 e RN-07.
| Espaço 08:00–18:00; reserva existente 10:00–11:00 criada por factory (sem endpoint de cancelamento).
| Cada linha do dataset é uma solicitação independente. Não prova concorrência real (Fase 14).
*/

beforeEach(function () {
    Carbon::setTestNow('2027-01-18T12:00:00Z');
    $this->espaco = Space::factory()->create(['opening_time' => '08:00', 'closing_time' => '18:00']);
    $this->existente = reservaExistente($this->espaco, '10:00', '11:00');
    $this->token = tokenDeUsuario($this);
});

afterEach(function () {
    Carbon::setTestNow();
});

function fotografiaDeReservas(): array
{
    return DB::table('reservations')->orderBy('id')->get()->map(fn ($linha) => (array) $linha)->all();
}

it('permite a reserva que não se sobrepõe (CA-06.4, CA-06.5)', function (string $inicio, string $fim) {
    enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($this->espaco, $inicio, $fim))->assertCreated();

    expect(Reservation::query()->count())->toBe(2);
})->with([
    'termina quando a existente começa (09:00–10:00)' => ['09:00', '10:00'],
    'começa quando a existente termina (11:00–12:00)' => ['11:00', '12:00'],
    'adjacente no início do funcionamento (08:00–09:00)' => ['08:00', '09:00'],
    'adjacente no fim do funcionamento (17:00–18:00)' => ['17:00', '18:00'],
    'bem depois da existente (15:00–16:00)' => ['15:00', '16:00'],
]);

it('rejeita a sobreposição total ou parcial com 409 reservation_conflict, sem alterar reservas (CA-06.4, RN-06)', function (string $inicio, string $fim) {
    $antes = fotografiaDeReservas();

    $resposta = enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($this->espaco, $inicio, $fim))->assertStatus(409);

    expect($resposta->json())->toBe(['message' => 'O espaço já está reservado neste período.', 'code' => 'reservation_conflict'])
        ->and(fotografiaDeReservas())->toBe($antes);
})->with([
    'sobreposição parcial no início (09:30–10:30)' => ['09:30', '10:30'],
    'mesmo intervalo (10:00–11:00)' => ['10:00', '11:00'],
    'contida na existente (10:15–10:45)' => ['10:15', '10:45'],
    'sobreposição parcial no fim (10:30–11:30)' => ['10:30', '11:30'],
    'contém a existente (09:00–12:00)' => ['09:00', '12:00'],
    'começa dentro e vai até o fim do dia (10:59–18:00)' => ['10:59', '18:00'],
    'um minuto dentro do início (09:00–10:01)' => ['09:00', '10:01'],
]);

it('rejeita com 422 os intervalos inválidos, sem alterar reservas (CA-06.3)', function (string $inicio, string $fim, string $diaDoFim) {
    $antes = fotografiaDeReservas();
    $corpo = corpoDeReserva($this->espaco, $inicio, $fim);
    $corpo['ends_at'] = "{$diaDoFim}T{$fim}:00-03:00";

    enviarComToken($this, 'POST', '/api/reservations', $this->token, $corpo)->assertStatus(422);

    expect(fotografiaDeReservas())->toBe($antes);
})->with([
    'antes da abertura (07:59–09:00)' => ['07:59', '09:00', '2027-01-20'],
    'depois do fechamento (17:00–18:01)' => ['17:00', '18:01', '2027-01-20'],
    'fim igual ao início (12:00–12:00)' => ['12:00', '12:00', '2027-01-20'],
    'fim anterior ao início (13:00–12:00)' => ['13:00', '12:00', '2027-01-20'],
    'vira o dia (17:00 até 08:00 do dia seguinte)' => ['17:00', '08:00', '2027-01-21'],
]);

it('não considera conflito uma reserva de outro espaço no mesmo intervalo (CA-06.5)', function () {
    $outro = Space::factory()->create(['opening_time' => '08:00', 'closing_time' => '18:00']);

    enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($outro, '10:00', '11:00'))->assertCreated();

    expect(Reservation::query()->where('space_id', $outro->id)->count())->toBe(1);
});

it('permite várias reservas adjacentes em sequência no mesmo espaço (CA-06.5)', function () {
    foreach ([['08:00', '09:00'], ['09:00', '10:00'], ['11:00', '12:00'], ['12:00', '13:00'], ['13:00', '14:00']] as [$inicio, $fim]) {
        enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($this->espaco, $inicio, $fim))->assertCreated();
    }

    expect(Reservation::query()->where('space_id', $this->espaco->id)->count())->toBe(6);
});

it('não considera conflito uma reserva cancelada: o horário volta a ficar disponível (CA-06.5, RN-07)', function () {
    $espaco = Space::factory()->create(['opening_time' => '08:00', 'closing_time' => '18:00']);
    $cancelada = reservaExistente($espaco, '10:00', '11:00', cancelada: true);

    enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($espaco, '10:00', '11:00'))->assertCreated();

    expect(Reservation::query()->where('space_id', $espaco->id)->count())->toBe(2)
        ->and($cancelada->fresh()->status->value)->toBe('cancelled');
});

it('rejeita a nova reserva sobre um horário ocupado por outra pessoa e depois permite no horário livre (CA-06.4)', function () {
    $outroToken = tokenDeUsuario($this, 'bruno@example.test');

    enviarComToken($this, 'POST', '/api/reservations', $outroToken, corpoDeReserva($this->espaco, '14:00', '15:00'))->assertCreated();
    enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($this->espaco, '14:30', '15:30'))->assertStatus(409);
    enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($this->espaco, '15:00', '16:00'))->assertCreated();

    expect(Reservation::query()->count())->toBe(3);
});

it('detecta o conflito com reserva em andamento e com reserva que ainda não começou (CA-06.4)', function () {
    Carbon::setTestNow('2027-01-20T14:30:00Z'); // 11:30 locais do dia 20; a existente 10:00–11:00 já terminou
    $emAndamento = reservaExistente($this->espaco, '11:00', '12:00'); // em andamento: 11:00–12:00

    // 11:45–12:30 começa depois de "agora" e ainda dentro da reserva em andamento.
    $resposta = enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($this->espaco, '11:45', '12:30'))->assertStatus(409);
    expect($resposta->json('code'))->toBe('reservation_conflict');
    enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($this->espaco, '12:00', '13:00'))->assertCreated();

    expect($emAndamento->fresh()->status->value)->toBe('confirmed');
});

it('trava a linha do espaço, lê o instante atual depois do lock e só então consulta e grava (RN-03, RN-06, RN-09)', function () {
    $momentos = [];
    $this->app->instance(BusinessClock::class, new class($momentos) extends BusinessClock
    {
        public function __construct(private array &$momentos) {}

        public function now(): Carbon
        {
            $this->momentos[] = collect(DB::getQueryLog())->pluck('query')->map(fn ($q) => strtolower($q))->all();

            return parent::now();
        }
    });
    DB::enableQueryLog();

    enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($this->espaco, '14:00', '15:00'))->assertCreated();

    $consultas = collect(DB::getQueryLog())->pluck('query')->map(fn ($q) => strtolower($q))->values();
    $trava = $consultas->search(fn ($q) => str_contains($q, 'from "spaces"') && str_contains($q, 'for update'));
    $sobreposicao = $consultas->search(fn ($q) => str_contains($q, 'from "reservations"') && str_contains($q, '"starts_at" <'));
    $insercao = $consultas->search(fn ($q) => str_starts_with($q, 'insert into "reservations"'));

    expect($trava)->not->toBeFalse()
        ->and($sobreposicao)->toBeGreaterThan($trava)
        ->and($insercao)->toBeGreaterThan($sobreposicao)
        ->and($momentos)->not->toBeEmpty()
        ->and(collect($momentos[0])->contains(fn ($q) => str_contains($q, 'from "spaces"') && str_contains($q, 'for update')))->toBeTrue();
});

it('envia os instantes da consulta de sobreposição como texto UTC com offset e microssegundos (decisão da Fase 3)', function () {
    DB::enableQueryLog();

    enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($this->espaco, '14:00', '15:00'))->assertCreated();

    $consulta = collect(DB::getQueryLog())->first(fn ($q) => str_contains(strtolower($q['query']), '"starts_at" <'));
    $instantes = collect($consulta['bindings'])->filter(fn ($b) => is_string($b) && str_contains($b, ':'));

    expect($instantes)->toHaveCount(2)
        ->and($instantes->values()->all())->toBe(['2027-01-20 18:00:00.000000+00:00', '2027-01-20 17:00:00.000000+00:00']);
});

it('traduz a violação real da Exclusion Constraint (23P01) no mesmo conflito 409 (RN-09)', function () {
    // A revalidação é desligada de propósito: só a constraint do PostgreSQL pode barrar o INSERT.
    $this->partialMock(ReservationRepository::class, fn ($mock) => $mock->shouldReceive('existsConfirmedOverlap')->once()->andReturnFalse());
    $antes = fotografiaDeReservas();

    $resposta = enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($this->espaco, '10:30', '11:30'))->assertStatus(409);

    expect($resposta->json())->toBe(['message' => 'O espaço já está reservado neste período.', 'code' => 'reservation_conflict'])
        ->and(fotografiaDeReservas())->toBe($antes);
});

it('não converte outro erro do banco em conflito: a violação de chave estrangeira propaga (RN-09)', function () {
    $repositorio = app(ReservationRepository::class);
    $inicio = (new BusinessClock)->atLocal('2027-01-20', '14:00');

    try {
        $repositorio->createConfirmedUnderSpaceLock($this->espaco->id, [
            'user_id' => 987654, 'starts_at' => $inicio, 'ends_at' => $inicio->copy()->addHour(),
        ], fn () => null);
        $this->fail('Era esperada uma QueryException.');
    } catch (QueryException $exception) {
        expect($exception)->not->toBeInstanceOf(ReservationConflictException::class)
            ->and($exception->getPrevious()->getCode())->toBe('23503');
    }

    // O savepoint preservou a conexão: ainda é possível consultar e criar.
    expect(Reservation::query()->count())->toBe(1);
    enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($this->espaco, '14:00', '15:00'))->assertCreated();
});

it('cria a reserva e sinaliza o conflito pelo Repository sem depender do HTTP (RN-06)', function () {
    $repositorio = app(ReservationRepository::class);
    $relogio = new BusinessClock;
    $usuario = User::factory()->create();

    $criada = $repositorio->createConfirmedUnderSpaceLock($this->espaco->id, [
        'user_id' => $usuario->id, 'starts_at' => $relogio->atLocal('2027-01-20', '12:00'), 'ends_at' => $relogio->atLocal('2027-01-20', '13:00'),
    ], fn () => null);

    expect($criada->space->id)->toBe($this->espaco->id)
        ->and(fn () => $repositorio->createConfirmedUnderSpaceLock($this->espaco->id, [
            'user_id' => $usuario->id, 'starts_at' => $relogio->atLocal('2027-01-20', '12:30'), 'ends_at' => $relogio->atLocal('2027-01-20', '13:30'),
        ], fn () => null))->toThrow(ReservationConflictException::class);
});
