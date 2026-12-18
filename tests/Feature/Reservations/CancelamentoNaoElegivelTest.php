<?php

use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use App\Support\BusinessClock;

/*
| US-08 — Cancelamento não elegível. Rastreabilidade: CA-08.4 e RN-14.
| Usa o relógio real e margens de pelo menos 30 minutos, porque a decisão final é do relógio do banco (R14).
*/

beforeEach(function () {
    $this->espaco = Space::factory()->create(['opening_time' => '00:00', 'closing_time' => '23:59']);
    $this->ana = User::factory()->create(['email' => 'ana@example.test']);
    $this->token = emitirToken($this, 'ana@example.test');
});

function reservaEm($teste, string $inicio, string $fim, bool $cancelada = false): Reservation
{
    $fabrica = Reservation::factory()->for($teste->espaco)->for($teste->ana)->state([
        'starts_at' => (new BusinessClock)->toUtc($inicio),
        'ends_at' => (new BusinessClock)->toUtc($fim),
    ]);

    return ($cancelada ? $fabrica->cancelled() : $fabrica)->create();
}

function tentarCancelar($teste, int|string $id)
{
    return enviarComToken($teste, 'PATCH', "/api/reservations/{$id}/cancel", $teste->token);
}

it('responde 404 padronizado para reserva inexistente (CA-08.4)', function () {
    $resposta = tentarCancelar($this, 999999)->assertNotFound();

    expect($resposta->json('code'))->toBe('not_found');
});

it('responde 404 para identificadores fora do intervalo de bigint ou não numéricos (CA-08.4)', function (string $id) {
    tentarCancelar($this, $id)->assertNotFound()->assertJsonPath('code', 'not_found');
})->with(['zero' => ['0'], 'maior que bigint' => ['9223372036854775808'], 'texto' => ['abc'], 'maior bigint válido' => ['9223372036854775807']]);

it('rejeita com 409 a reserva já cancelada, sem alterar o registro (CA-08.4, RN-14)', function () {
    $reserva = reservaEm($this, now()->addDays(3), now()->addDays(3)->addHour(), cancelada: true);
    $antes = DB::table('reservations')->where('id', $reserva->id)->first();

    $resposta = tentarCancelar($this, $reserva->id)->assertStatus(409);

    expect($resposta->json('code'))->toBe('reservation_not_cancellable')
        ->and($resposta->json('message'))->toBe('A reserva não pode ser cancelada.')
        ->and(DB::table('reservations')->where('id', $reserva->id)->first())->toEqual($antes);
});

it('rejeita com 409 a reserva em andamento, sem alterar o registro (CA-08.4, RN-14)', function () {
    $reserva = reservaEm($this, now()->subMinutes(30), now()->addMinutes(30));
    $antes = DB::table('reservations')->where('id', $reserva->id)->first();

    tentarCancelar($this, $reserva->id)->assertStatus(409)->assertJsonPath('code', 'reservation_not_cancellable');

    expect(DB::table('reservations')->where('id', $reserva->id)->first())->toEqual($antes)
        ->and($reserva->fresh()->status->value)->toBe('confirmed');
});

it('rejeita com 409 a reserva passada, sem alterar o registro (CA-08.4, RN-14)', function () {
    $reserva = reservaEm($this, now()->subDays(3), now()->subDays(3)->addHour());
    $antes = DB::table('reservations')->where('id', $reserva->id)->first();

    tentarCancelar($this, $reserva->id)->assertStatus(409)->assertJsonPath('code', 'reservation_not_cancellable');

    expect(DB::table('reservations')->where('id', $reserva->id)->first())->toEqual($antes);
});

it('cancelar duas vezes: a primeira dá 200 e a segunda 409, mantendo o primeiro cancelled_at (CA-08.4)', function () {
    $reserva = reservaEm($this, now()->addDays(3), now()->addDays(3)->addHour());

    tentarCancelar($this, $reserva->id)->assertOk();
    $primeiro = DB::table('reservations')->where('id', $reserva->id)->value('cancelled_at');

    tentarCancelar($this, $reserva->id)->assertStatus(409)->assertJsonPath('code', 'reservation_not_cancellable');

    expect(DB::table('reservations')->where('id', $reserva->id)->value('cancelled_at'))->toBe($primeiro);
});

it('a reserva alheia e inelegível continua respondendo 403, e não 409 (CA-08.4, RN-08)', function () {
    $bruno = User::factory()->create();
    $alheia = Reservation::factory()->for($this->espaco)->for($bruno)->state([
        'starts_at' => now()->subDays(3), 'ends_at' => now()->subDays(3)->addHour(),
    ])->create();

    tentarCancelar($this, $alheia->id)->assertForbidden();
});
