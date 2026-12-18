<?php

use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Support\Carbon;

/*
| US-08 — Cancelamento da própria reserva (PATCH /api/reservations/{reservation}/cancel).
| Rastreabilidade: CA-08.1, CA-08.2, CA-08.3, RN-07, RN-08 e RN-10. Tokens Sanctum reais; reservas por factory.
| Reservas em data local dinâmica (3 dias à frente do relógio real); o relógio do banco decide o cancelamento (R14).
*/

beforeEach(function () {
    // Data futura dinâmica (3 dias à frente, no dia local), calculada com o relógio real ANTES de congelar o da
    // aplicação: o teste não envelhece. O relógio do banco (R14) permanece o real e não é simulado.
    $relogio = new BusinessClock;
    $this->dia = $relogio->toLocal($relogio->now())->addDays(3)->format('Y-m-d');
    Carbon::setTestNow($relogio->now()->startOfMinute());
    $this->espaco = Space::factory()->create(['opening_time' => '08:00', 'closing_time' => '18:00']);
    $this->ana = User::factory()->create(['email' => 'ana@example.test']);
    $this->bruno = User::factory()->create(['email' => 'bruno@example.test']);
    $this->token = emitirToken($this, 'ana@example.test');
});

afterEach(function () {
    Carbon::setTestNow();
});

function cancelar($teste, ?string $token, int|string $id, array $corpo = [])
{
    return enviarComToken($teste, 'PATCH', "/api/reservations/{$id}/cancel", $token, $corpo);
}

function linhas(): array
{
    return DB::table('reservations')->orderBy('id')->get()->map(fn ($l) => (array) $l)->all();
}

it('cancela a própria reserva futura, registra o status e o momento, e preserva o registro (CA-08.1, RN-10)', function () {
    $reserva = reservaExistente($this->espaco, '10:00', '11:00', $this->dia, usuario: $this->ana);

    $resposta = cancelar($this, $this->token, $reserva->id)->assertOk();

    expect($resposta->json('data.id'))->toBe($reserva->id)
        ->and($resposta->json('data.status'))->toBe('cancelled')
        ->and($resposta->json('data.cancelled_at'))->toEndWith('-03:00')
        ->and($resposta->json('data.starts_at'))->toBe("{$this->dia}T10:00:00-03:00")
        ->and($resposta->json('data.space.id'))->toBe($this->espaco->id)
        ->and(array_keys($resposta->json('data')))->toBe(['id', 'space', 'starts_at', 'ends_at', 'status', 'created_at', 'cancelled_at']);

    $banco = $reserva->fresh();

    expect(Reservation::query()->count())->toBe(1)
        ->and($banco->status->value)->toBe('cancelled')
        ->and($banco->cancelled_at)->not->toBeNull()
        ->and($banco->user_id)->toBe($this->ana->id)
        ->and($banco->starts_at->equalTo($reserva->starts_at))->toBeTrue();
});

it('cancela mesmo com o espaço desativado (CA-08.1)', function () {
    $reserva = reservaExistente($this->espaco, '10:00', '11:00', $this->dia, usuario: $this->ana);
    $this->espaco->update(['is_active' => false]);

    cancelar($this, $this->token, $reserva->id)->assertOk()->assertJsonPath('data.status', 'cancelled');

    expect($reserva->fresh()->status->value)->toBe('cancelled');
});

it('o administrador cancela as próprias reservas (CA-08.1, RN-08)', function () {
    $tokenAdmin = tokenDeAdmin($this);
    $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();
    $reserva = reservaExistente($this->espaco, '10:00', '11:00', $this->dia, usuario: $admin);

    cancelar($this, $tokenAdmin, $reserva->id)->assertOk();

    expect($reserva->fresh()->status->value)->toBe('cancelled');
});

it('ignora corpo e parâmetros: o responsável vem só do usuário autenticado (CA-08.1, CA-08.3)', function () {
    $doBruno = reservaExistente($this->espaco, '10:00', '11:00', $this->dia, usuario: $this->bruno);

    cancelar($this, $this->token, $doBruno->id, ['user_id' => $this->bruno->id, 'owner_id' => $this->bruno->id])->assertForbidden();

    expect($doBruno->fresh()->status->value)->toBe('confirmed');
});

it('depois do cancelamento o intervalo fica livre na disponibilidade e outra pessoa consegue reservá-lo (CA-08.2, RN-07)', function () {
    $reserva = reservaExistente($this->espaco, '10:00', '11:00', $this->dia, usuario: $this->ana);
    $tokenBruno = emitirToken($this, 'bruno@example.test');

    $antes = chamarComToken($this, 'GET', "/api/spaces/{$this->espaco->id}/availability?date={$this->dia}", $tokenBruno)->assertOk();
    expect($antes->json('data.occupied'))->toHaveCount(1);

    cancelar($this, $this->token, $reserva->id)->assertOk();

    $depois = chamarComToken($this, 'GET', "/api/spaces/{$this->espaco->id}/availability?date={$this->dia}", $tokenBruno)->assertOk();
    expect($depois->json('data.occupied'))->toBe([])
        ->and($depois->json('data.free'))->toHaveCount(1);

    enviarComToken($this, 'POST', '/api/reservations', $tokenBruno, corpoDeReserva($this->espaco, '10:00', '11:00', $this->dia))->assertCreated();

    // O registro cancelado continua consultável, ao lado da nova reserva confirmada.
    chamarComToken($this, 'GET', "/api/reservations/{$reserva->id}", $this->token)->assertOk()->assertJsonPath('data.status', 'cancelled');
    expect(Reservation::query()->count())->toBe(2)
        ->and(Reservation::query()->where('status', 'confirmed')->count())->toBe(1);
});

it('o cancelamento aparece no histórico da lista pessoal (CA-08.1, RN-10)', function () {
    $reserva = reservaExistente($this->espaco, '10:00', '11:00', $this->dia, usuario: $this->ana);

    cancelar($this, $this->token, $reserva->id)->assertOk();

    $lista = chamarComToken($this, 'GET', '/api/reservations', $this->token)->assertOk();

    expect(collect($lista->json('data'))->pluck('status', 'id')->all())->toBe([$reserva->id => 'cancelled']);
});

it('nega com 403 o cancelamento de reserva alheia, a usuário comum e a administrador, sem alterar nada (CA-08.3, RN-08)', function () {
    $doBruno = reservaExistente($this->espaco, '10:00', '11:00', $this->dia, usuario: $this->bruno);
    $antes = linhas();

    foreach ([$this->token, tokenDeAdmin($this)] as $token) {
        $resposta = cancelar($this, $token, $doBruno->id)->assertForbidden();

        expect($resposta->json('code'))->toBe('forbidden');
    }

    expect(linhas())->toBe($antes);
});

it('exige autenticação, com 401 padronizado (CA-08.3)', function () {
    $reserva = reservaExistente($this->espaco, '10:00', '11:00', $this->dia, usuario: $this->ana);
    $antes = linhas();

    cancelar($this, null, $reserva->id)->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
    cancelar($this, '999|invalido', $reserva->id)->assertUnauthorized();

    expect(linhas())->toBe($antes);
});

it('o cancelamento só responde ao método PATCH (CA-08.1)', function () {
    $reserva = reservaExistente($this->espaco, '10:00', '11:00', $this->dia, usuario: $this->ana);

    foreach (['GET', 'POST', 'PUT', 'DELETE'] as $metodo) {
        enviarComToken($this, $metodo, "/api/reservations/{$reserva->id}/cancel", $this->token)->assertStatus(405);
    }

    expect($reserva->fresh()->status->value)->toBe('confirmed');
});

it('não existe exclusão de reservas: DELETE na reserva não é permitido (RN-10)', function () {
    $reserva = reservaExistente($this->espaco, '10:00', '11:00', $this->dia, usuario: $this->ana);

    enviarComToken($this, 'DELETE', "/api/reservations/{$reserva->id}", $this->token)->assertStatus(405);

    expect(Reservation::query()->count())->toBe(1);
});
