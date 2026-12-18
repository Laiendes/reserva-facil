<?php

use App\Enums\ReservationStatusEnum;
use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Carbon;

/*
| US-06 — Criação de reserva (POST /api/reservations). Rastreabilidade: CA-06.1, CA-06.2, CA-03.5,
| RN-01 e RN-02. Tempo congelado em 2027-01-18 09:00 (America/Fortaleza); reservas no dia 2027-01-20.
*/

beforeEach(function () {
    Carbon::setTestNow('2027-01-18T12:00:00Z');
    $this->espaco = Space::factory()->create(['name' => 'Sala Aurora', 'opening_time' => '08:00', 'closing_time' => '18:00']);
});

afterEach(function () {
    Carbon::setTestNow();
});

it('cria uma reserva confirmada vinculada ao usuário autenticado (CA-06.1)', function () {
    $ana = User::factory()->create(['email' => 'ana@example.test']);
    $token = emitirToken($this, 'ana@example.test');

    $resposta = enviarComToken($this, 'POST', '/api/reservations', $token, corpoDeReserva($this->espaco, '10:00', '11:00'))->assertCreated();

    expect($resposta->json('data'))->toHaveKeys(['id', 'space', 'starts_at', 'ends_at', 'status', 'created_at', 'cancelled_at'])
        ->and($resposta->json('data.status'))->toBe('confirmed')
        ->and($resposta->json('data.space'))->toBe(['id' => $this->espaco->id, 'name' => 'Sala Aurora'])
        ->and($resposta->json('data.starts_at'))->toBe('2027-01-20T10:00:00-03:00')
        ->and($resposta->json('data.ends_at'))->toBe('2027-01-20T11:00:00-03:00')
        ->and($resposta->json('data.cancelled_at'))->toBeNull();

    $reserva = Reservation::query()->firstOrFail();

    expect($reserva->user_id)->toBe($ana->id)
        ->and($reserva->space_id)->toBe($this->espaco->id)
        ->and($reserva->status)->toBe(ReservationStatusEnum::Confirmed)
        ->and($reserva->cancelled_at)->toBeNull()
        ->and(Reservation::query()->count())->toBe(1);
});

it('armazena os instantes em UTC, com o instante exato informado (CA-06.1)', function () {
    $token = tokenDeUsuario($this);

    enviarComToken($this, 'POST', '/api/reservations', $token, corpoDeReserva($this->espaco, '10:00', '11:00'))->assertCreated();

    $linha = DB::selectOne("select to_char(starts_at at time zone 'UTC', 'YYYY-MM-DD HH24:MI:SS.US') as inicio, to_char(ends_at at time zone 'UTC', 'YYYY-MM-DD HH24:MI:SS.US') as fim from reservations");

    expect($linha->inicio)->toBe('2027-01-20 13:00:00.000000')
        ->and($linha->fim)->toBe('2027-01-20 14:00:00.000000');
});

it('não confunde o responsável: administradores também reservam em seu próprio nome (CA-06.1)', function () {
    User::factory()->admin()->create(['email' => 'admin@example.test']);
    $token = emitirToken($this, 'admin@example.test');

    enviarComToken($this, 'POST', '/api/reservations', $token, corpoDeReserva($this->espaco, '10:00', '11:00'))->assertCreated();

    expect(Reservation::query()->firstOrFail()->user->email)->toBe('admin@example.test');
});

it('sinaliza espaço inexistente com 422 e erro em space_id, sem criar reserva (CA-06.2)', function () {
    $token = tokenDeUsuario($this);
    $corpo = corpoDeReserva($this->espaco, '10:00', '11:00');
    $corpo['space_id'] = 999999;

    $resposta = enviarComToken($this, 'POST', '/api/reservations', $token, $corpo)->assertStatus(422);

    expect($resposta->json('code'))->toBe('validation_failed')
        ->and($resposta->json('errors'))->toHaveKey('space_id')
        ->and(Reservation::query()->count())->toBe(0);
});

it('impede reserva em espaço inativo com 409 space_inactive, sem criar reserva (CA-06.2, RN-02)', function () {
    $this->espaco->update(['is_active' => false]);
    $token = tokenDeUsuario($this);

    $resposta = enviarComToken($this, 'POST', '/api/reservations', $token, corpoDeReserva($this->espaco, '10:00', '11:00'))->assertStatus(409);

    expect($resposta->json())->toBe(['message' => 'O espaço está inativo.', 'code' => 'space_inactive'])
        ->and(Reservation::query()->count())->toBe(0);
});

it('impede novas reservas após a desativação e volta a permitir após a reativação (CA-03.5, RN-02)', function () {
    $adminToken = tokenDeAdmin($this);
    $usuarioToken = tokenDeUsuario($this);
    $corpo = corpoDeReserva($this->espaco, '10:00', '11:00');

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $adminToken, ['is_active' => false])->assertOk();
    enviarComToken($this, 'POST', '/api/reservations', $usuarioToken, $corpo)->assertStatus(409)->assertJsonPath('code', 'space_inactive');
    expect(Reservation::query()->count())->toBe(0);

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $adminToken, ['is_active' => true])->assertOk();
    enviarComToken($this, 'POST', '/api/reservations', $usuarioToken, $corpo)->assertCreated();

    expect(Reservation::query()->count())->toBe(1);
});

it('mantém as reservas já existentes ao tentar reservar em espaço desativado (CA-03.5)', function () {
    $existente = reservaExistente($this->espaco, '14:00', '15:00');
    $this->espaco->update(['is_active' => false]);
    $token = tokenDeUsuario($this);

    enviarComToken($this, 'POST', '/api/reservations', $token, corpoDeReserva($this->espaco, '10:00', '11:00'))->assertStatus(409);

    expect(Reservation::query()->count())->toBe(1)
        ->and($existente->fresh()->status)->toBe(ReservationStatusEnum::Confirmed);
});

it('nega a criação sem token com 401 e não cria reserva (RN-01)', function () {
    $resposta = enviarComToken($this, 'POST', '/api/reservations', null, corpoDeReserva($this->espaco, '10:00', '11:00'))->assertStatus(401);

    expect($resposta->json())->toBe(['message' => 'Não autenticado.', 'code' => 'unauthenticated'])
        ->and(Reservation::query()->count())->toBe(0);
});

it('rejeita campos ausentes e tipos inválidos em space_id, starts_at e ends_at com 422 (CA-06.1)', function (array $alteracao, string $campo) {
    $token = tokenDeUsuario($this);
    $corpo = array_merge(corpoDeReserva($this->espaco, '10:00', '11:00'), $alteracao);
    foreach ($alteracao as $chave => $valor) {
        if ($valor === '__remover__') {
            unset($corpo[$chave]);
        }
    }

    $resposta = enviarComToken($this, 'POST', '/api/reservations', $token, $corpo)->assertStatus(422);

    expect($resposta->json('errors'))->toHaveKey($campo)
        ->and(Reservation::query()->count())->toBe(0);
})->with([
    'space_id ausente' => [['space_id' => '__remover__'], 'space_id'],
    'space_id nulo' => [['space_id' => null], 'space_id'],
    'space_id zero' => [['space_id' => 0], 'space_id'],
    'space_id negativo' => [['space_id' => -1], 'space_id'],
    'space_id texto' => [['space_id' => 'abc'], 'space_id'],
    'space_id array' => [['space_id' => [1]], 'space_id'],
    'space_id decimal' => [['space_id' => 1.5], 'space_id'],
    'space_id acima do bigint' => [['space_id' => 9223372036854775807 + 1], 'space_id'],
    'starts_at ausente' => [['starts_at' => '__remover__'], 'starts_at'],
    'starts_at nulo' => [['starts_at' => null], 'starts_at'],
    'starts_at array' => [['starts_at' => ['2027-01-20T10:00:00-03:00']], 'starts_at'],
    'starts_at número' => [['starts_at' => 1800000000], 'starts_at'],
    'ends_at ausente' => [['ends_at' => '__remover__'], 'ends_at'],
    'ends_at nulo' => [['ends_at' => null], 'ends_at'],
    'ends_at array' => [['ends_at' => ['x']], 'ends_at'],
]);
