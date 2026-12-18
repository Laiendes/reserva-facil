<?php

use App\Models\Reservation;
use App\Models\Space;

/*
| US-03 — Desativação preserva as reservas. Rastreabilidade: CA-03.5, CA-03.6 e RN-02.
| As reservas são criadas por factory (nenhum endpoint de reserva é usado) e o estado é verificado no banco.
*/

function fotografiaDasReservas(): array
{
    return DB::table('reservations')->orderBy('id')->get()->map(fn ($linha) => (array) $linha)->all();
}

it('mantém inalteradas, no banco, as reservas confirmadas e canceladas ao desativar o espaço (CA-03.5, RN-02)', function () {
    $espaco = Space::factory()->create();
    Reservation::factory()->for($espaco)->future()->create();
    Reservation::factory()->for($espaco)->ongoing()->create();
    Reservation::factory()->for($espaco)->past()->create();
    Reservation::factory()->for($espaco)->cancelled()->future()->create();

    $antes = fotografiaDasReservas();
    $token = tokenDeAdmin($this);

    enviarComToken($this, 'PATCH', "/api/spaces/{$espaco->id}", $token, ['is_active' => false])->assertOk();

    $depois = fotografiaDasReservas();

    expect($espaco->fresh()->is_active)->toBeFalse()
        ->and($depois)->toHaveCount(4)
        ->and($depois)->toBe($antes)
        ->and(array_column($depois, 'status'))->toBe(['confirmed', 'confirmed', 'confirmed', 'cancelled']);
});

it('não cancela nem apaga reservas ao desativar e reativar o espaço (CA-03.5)', function () {
    $espaco = Space::factory()->create();
    Reservation::factory()->for($espaco)->future()->create();
    $antes = fotografiaDasReservas();
    $token = tokenDeAdmin($this);

    enviarComToken($this, 'PATCH', "/api/spaces/{$espaco->id}", $token, ['is_active' => false])->assertOk();
    enviarComToken($this, 'PATCH', "/api/spaces/{$espaco->id}", $token, ['is_active' => true])->assertOk();

    expect(fotografiaDasReservas())->toBe($antes);
});

it('não altera reservas anteriores ao mudar capacidade e descrição (CA-03.6)', function () {
    $espaco = Space::factory()->create(['capacity' => 8, 'description' => 'Antes']);
    Reservation::factory()->for($espaco)->future()->create();
    Reservation::factory()->for($espaco)->ongoing()->create();
    Reservation::factory()->for($espaco)->cancelled()->future()->create();
    $antes = fotografiaDasReservas();
    $token = tokenDeAdmin($this);

    enviarComToken($this, 'PATCH', "/api/spaces/{$espaco->id}", $token, ['capacity' => 2, 'description' => 'Depois'])->assertOk();

    expect($espaco->fresh()->capacity)->toBe(2)
        ->and(fotografiaDasReservas())->toBe($antes);
});

it('não afeta as reservas de outros espaços (CA-03.5)', function () {
    $alvo = Space::factory()->create();
    $outro = Space::factory()->create();
    Reservation::factory()->for($outro)->future()->create();
    $antes = fotografiaDasReservas();
    $token = tokenDeAdmin($this);

    enviarComToken($this, 'PATCH', "/api/spaces/{$alvo->id}", $token, ['is_active' => false])->assertOk();

    expect($outro->fresh()->is_active)->toBeTrue()
        ->and(fotografiaDasReservas())->toBe($antes);
});
