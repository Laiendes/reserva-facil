<?php

use App\Models\Reservation;
use App\Models\Space;
use App\Support\BusinessClock;
use Illuminate\Support\Carbon;

/*
| US-03 — Alteração do horário de funcionamento (RN-05, CA-03.6). Tempo congelado em
| 2027-03-10 10:30 (America/Fortaleza); a reserva "em andamento" é de 10:00 às 11:00 do mesmo dia local.
*/

beforeEach(function () {
    Carbon::setTestNow('2027-03-10T13:30:00Z'); // 10:30 em Fortaleza
    $this->relogio = new BusinessClock;
    $this->espaco = Space::factory()->create(['opening_time' => '08:00', 'closing_time' => '18:00']);
    $this->token = tokenDeAdmin($this);
});

afterEach(function () {
    Carbon::setTestNow();
});

function reservarNoDia(Space $espaco, string $dia, string $inicio, string $fim, bool $cancelada = false): Reservation
{
    $relogio = new BusinessClock;
    $fabrica = Reservation::factory()->for($espaco)->state([
        'starts_at' => $relogio->atLocal($dia, $inicio),
        'ends_at' => $relogio->atLocal($dia, $fim),
    ]);

    return ($cancelada ? $fabrica->cancelled() : $fabrica)->create();
}

function horarioDoEspaco(Space $espaco): array
{
    return $espaco->fresh()->only(['opening_time', 'closing_time']);
}

it('rejeita fechar antes do fim de uma reserva confirmada futura e mantém o horário anterior (CA-03.6, RN-05)', function () {
    reservarNoDia($this->espaco, '2027-03-11', '10:00', '11:00');

    $resposta = enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $this->token, ['closing_time' => '10:30'])->assertStatus(409);

    expect($resposta->json())->toBe(['message' => 'O novo horário conflita com reservas existentes.', 'code' => 'space_hours_conflict'])
        ->and(horarioDoEspaco($this->espaco))->toBe(['opening_time' => '08:00', 'closing_time' => '18:00']);
});

it('rejeita abrir depois do início de uma reserva confirmada futura (CA-03.6, RN-05)', function () {
    reservarNoDia($this->espaco, '2027-03-11', '10:00', '11:00');

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $this->token, ['opening_time' => '10:30'])->assertStatus(409);

    expect(horarioDoEspaco($this->espaco))->toBe(['opening_time' => '08:00', 'closing_time' => '18:00']);
});

it('rejeita a alteração que afeta uma reserva em andamento (CA-03.6, RN-05)', function (array $corpo) {
    reservarNoDia($this->espaco, '2027-03-10', '10:00', '11:00'); // em andamento às 10:30

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $this->token, $corpo)->assertStatus(409)
        ->assertJsonPath('code', 'space_hours_conflict');

    expect(horarioDoEspaco($this->espaco))->toBe(['opening_time' => '08:00', 'closing_time' => '18:00']);
})->with([
    'fechar antes do fim' => [['closing_time' => '10:45']],
    'abrir depois do início' => [['opening_time' => '10:15']],
]);

it('rejeita a alteração conjunta quando qualquer um dos lados deixa reserva fora do funcionamento (CA-03.6)', function () {
    reservarNoDia($this->espaco, '2027-03-12', '09:00', '10:00');

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $this->token, ['opening_time' => '09:30', 'closing_time' => '20:00'])->assertStatus(409);

    expect(horarioDoEspaco($this->espaco))->toBe(['opening_time' => '08:00', 'closing_time' => '18:00']);
});

it('aceita fechar exatamente no fim e abrir exatamente no início das reservas (CA-03.6, RN-05)', function () {
    reservarNoDia($this->espaco, '2027-03-11', '10:00', '11:00');

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $this->token, ['opening_time' => '10:00', 'closing_time' => '11:00'])
        ->assertOk();

    expect(horarioDoEspaco($this->espaco))->toBe(['opening_time' => '10:00', 'closing_time' => '11:00']);
});

it('aceita a alteração quando só há reservas encerradas ou canceladas fora do novo horário (CA-03.6)', function () {
    reservarNoDia($this->espaco, '2027-03-09', '08:00', '09:00'); // encerrada (ontem)
    reservarNoDia($this->espaco, '2027-03-10', '08:30', '09:30'); // encerrada (hoje, antes de agora)
    reservarNoDia($this->espaco, '2027-03-11', '08:00', '09:00', cancelada: true); // futura, mas cancelada

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $this->token, ['opening_time' => '10:00'])->assertOk();

    expect(horarioDoEspaco($this->espaco))->toBe(['opening_time' => '10:00', 'closing_time' => '18:00']);
});

it('considera reserva que termina exatamente agora como encerrada (CA-03.6)', function () {
    reservarNoDia($this->espaco, '2027-03-10', '09:30', '10:30'); // termina 10:30, o instante atual

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $this->token, ['opening_time' => '10:30'])->assertOk();
});

it('ignora reservas de outros espaços ao validar o novo horário (CA-03.6)', function () {
    $outro = Space::factory()->create();
    reservarNoDia($outro, '2027-03-11', '08:00', '09:00');

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $this->token, ['opening_time' => '12:00'])->assertOk();
});

it('permite ampliar o horário mesmo com reservas futuras (CA-03.6)', function () {
    reservarNoDia($this->espaco, '2027-03-11', '10:00', '11:00');

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $this->token, ['opening_time' => '06:00', 'closing_time' => '22:00'])->assertOk();
});

it('não aplica a regra de horário às alterações de capacidade, descrição e estado (CA-03.6)', function () {
    reservarNoDia($this->espaco, '2027-03-11', '10:00', '11:00');

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $this->token, ['capacity' => 3, 'description' => 'x', 'is_active' => false])->assertOk();
});

it('avalia o horário local de America/Fortaleza, e não o horário UTC, ao validar (CA-03.6, RN-05)', function () {
    // 10:00-11:00 local = 13:00Z-14:00Z. Fechar às 13:30 "em UTC" não conflitaria; em hora local, conflita.
    reservarNoDia($this->espaco, '2027-03-11', '10:00', '11:00');

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $this->token, ['closing_time' => '13:30'])->assertOk();
    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $this->token, ['closing_time' => '10:30'])->assertStatus(409);
});

it('trava a linha do espaço com FOR UPDATE dentro de uma transação e valida sob o lock (RN-05)', function () {
    DB::enableQueryLog();

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $this->token, ['closing_time' => '17:00'])->assertOk();

    $consultas = collect(DB::getQueryLog())->pluck('query')->map(fn ($q) => strtolower($q))->values();
    $trava = $consultas->search(fn ($q) => str_contains($q, 'from "spaces"') && str_contains($q, 'for update'));
    $verificacao = $consultas->search(fn ($q) => str_contains($q, 'from "reservations"'));
    $gravacao = $consultas->search(fn ($q) => str_starts_with($q, 'update "spaces"'));

    expect($trava)->not->toBeFalse()
        ->and($verificacao)->toBeGreaterThan($trava)
        ->and($gravacao)->toBeGreaterThan($verificacao);
});

it('rejeita com 422, e não 409, uma combinação de horários que deixaria abertura >= fechamento (CA-03.2)', function () {
    reservarNoDia($this->espaco, '2027-03-11', '10:00', '11:00');

    enviarComToken($this, 'PATCH', "/api/spaces/{$this->espaco->id}", $this->token, ['opening_time' => '19:00'])->assertStatus(422);
});
