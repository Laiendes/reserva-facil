<?php

use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Carbon;

/*
| US-06 — O responsável é sempre o usuário autenticado. Rastreabilidade: CA-06.7 e RN-13.
*/

beforeEach(function () {
    Carbon::setTestNow('2027-01-18T12:00:00Z');
    $this->espaco = Space::factory()->create(['opening_time' => '08:00', 'closing_time' => '18:00']);
    $this->ana = User::factory()->create(['email' => 'ana@example.test']);
    $this->bruno = User::factory()->create(['email' => 'bruno@example.test']);
    $this->token = emitirToken($this, 'ana@example.test');
});

afterEach(function () {
    Carbon::setTestNow();
});

it('rejeita a chave user_id presente, com qualquer valor, e não cria reserva (CA-06.7, RN-13)', function (mixed $valor) {
    $valor = match ($valor) {
        '__bruno__' => $this->bruno->id,
        '__proprio__' => $this->ana->id,
        default => $valor,
    };
    $corpo = corpoDeReserva($this->espaco, '10:00', '11:00') + ['user_id' => $valor];

    $resposta = enviarComToken($this, 'POST', '/api/reservations', $this->token, $corpo)->assertStatus(422);

    expect($resposta->json('errors'))->toHaveKey('user_id')
        ->and(Reservation::query()->count())->toBe(0);
})->with([
    'id de outra pessoa' => ['__bruno__'],
    'id do próprio usuário' => ['__proprio__'],
    'nulo' => [null],
    'vazio' => [''],
    'zero' => [0],
    'falso' => [false],
    'array' => [[]],
    'texto' => ['bruno@example.test'],
]);

it('cria a reserva sempre em nome do usuário autenticado, nunca de outra pessoa (CA-06.7)', function () {
    enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($this->espaco, '10:00', '11:00'))->assertCreated();

    $reserva = Reservation::query()->firstOrFail();

    expect($reserva->user_id)->toBe($this->ana->id)
        ->and($reserva->user_id)->not->toBe($this->bruno->id);
});

it('cada usuário autenticado vira o responsável da própria reserva (CA-06.7)', function () {
    $tokenBruno = emitirToken($this, 'bruno@example.test');

    enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($this->espaco, '10:00', '11:00'))->assertCreated();
    enviarComToken($this, 'POST', '/api/reservations', $tokenBruno, corpoDeReserva($this->espaco, '11:00', '12:00'))->assertCreated();

    expect(Reservation::query()->orderBy('starts_at')->pluck('user_id')->all())
        ->toBe([$this->ana->id, $this->bruno->id]);
});

it('ignora campos fora do contrato (owner_id, status, cancelled_at): responsável e estado vêm só do servidor (CA-06.7)', function () {
    $corpo = corpoDeReserva($this->espaco, '10:00', '11:00') + ['owner_id' => $this->bruno->id, 'status' => 'cancelled', 'cancelled_at' => '2027-01-01T00:00:00Z'];

    enviarComToken($this, 'POST', '/api/reservations', $this->token, $corpo)->assertCreated();

    $reserva = Reservation::query()->firstOrFail();

    expect($reserva->user_id)->toBe($this->ana->id)
        ->and($reserva->status->value)->toBe('confirmed')
        ->and($reserva->cancelled_at)->toBeNull();
});
