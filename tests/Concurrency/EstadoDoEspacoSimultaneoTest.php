<?php

use App\Models\Reservation;
use App\Models\Space;
use Tests\Concurrency\Support\ConcurrentRunner as Runner;

/*
| Criação de reserva × alteração do espaço, disputadas de verdade (CA-03.5, CA-03.6, RN-02, RN-05, RN-09; R1 e R10).
| Ambas as operações travam a linha do espaço e há dois desfechos possíveis em cada cenário. Criação e desativação
| PODEM ambas ter sucesso (a desativação preserva a reserva confirmada, CA-03.5); criação e alteração incompatível do
| horário NÃO podem (CA-03.6): uma delas é sempre recusada.
| A corrida não escolhe o vencedor: cada rodada deve cair em A ou em B, e qualquer outro resultado reprova.
| As variantes "ordem determinística" executam os dois desfechos em sequência (processos HTTP reais, sem corrida)
| para provar que cada ramo, isoladamente, produz o resultado previsto.
*/

const RODADAS_DE_ESTADO = 6;

function requisicaoDeCriacao(int $espacoId, string $dia, string $inicio, string $fim): array
{
    [, $token] = Runner::usuarioComToken();

    return ['token' => $token, 'method' => 'POST', 'url' => '/api/reservations', 'body' => Runner::corpoDeReserva($espacoId, $dia, $inicio, $fim)];
}

function requisicaoDeAlteracao(string $tokenDeAdmin, int $espacoId, array $corpo): array
{
    return ['token' => $tokenDeAdmin, 'method' => 'PATCH', 'url' => "/api/spaces/{$espacoId}", 'body' => $corpo];
}

it('criação e desativação simultâneas do mesmo espaço terminam sempre em A (201 + 200, reserva preservada) ou B (200 + 409 space_inactive, sem reserva) (CA-03.5, RN-02, RN-09)', function () {
    [, $admin] = Runner::usuarioComToken(admin: true);
    $dia = Runner::diaFuturo();
    $desfechos = ['A' => 0, 'B' => 0];

    for ($rodada = 1; $rodada <= RODADAS_DE_ESTADO; $rodada++) {
        $espaco = Runner::espaco();

        $resultados = Runner::executar([
            requisicaoDeCriacao($espaco->id, $dia, '10:00', '11:00'),
            requisicaoDeAlteracao($admin, $espaco->id, ['is_active' => false]),
        ]);
        [$criacao, $desativacao] = $resultados;

        $reservas = Reservation::query()->where('space_id', $espaco->id)->get();

        // A desativação nunca falha, e o estado final é sempre "inativo".
        expect($desativacao['status'])->toBe(200)
            ->and(Space::query()->find($espaco->id)->is_active)->toBeFalse()
            ->and(Runner::simultaneos($resultados))->toBeTrue();

        if ($criacao['status'] === 201) {
            // A: a criação venceu; a desativação preserva a reserva confirmada (CA-03.5).
            expect($reservas)->toHaveCount(1)
                ->and($reservas->first()->status->value)->toBe('confirmed')
                ->and($reservas->first()->cancelled_at)->toBeNull();
            $desfecho = 'A';
        } else {
            // B: a desativação venceu; a criação é rejeitada e não deixa linha.
            expect($criacao['status'])->toBe(409)
                ->and($criacao['code'])->toBe('space_inactive')
                ->and($reservas)->toHaveCount(0);
            $desfecho = 'B';
        }

        $desfechos[$desfecho]++;
        Runner::registrar("criação × desativação (rodada {$rodada})", $resultados, $desfecho);
    }

    expect($desfechos['A'] + $desfechos['B'])->toBe(RODADAS_DE_ESTADO);
})->group('CA-03.5', 'RN-02', 'RN-09');

it('criação e alteração incompatível do horário simultâneas terminam sempre em A (201 + 409 space_hours_conflict) ou B (200 + 422), nunca ambas com sucesso (CA-03.6, RN-05, RN-09)', function () {
    [, $admin] = Runner::usuarioComToken(admin: true);
    $dia = Runner::diaFuturo();
    $desfechos = ['A' => 0, 'B' => 0];

    for ($rodada = 1; $rodada <= RODADAS_DE_ESTADO; $rodada++) {
        $espaco = Runner::espaco('08:00', '18:00');

        $resultados = Runner::executar([
            requisicaoDeCriacao($espaco->id, $dia, '17:00', '18:00'),
            requisicaoDeAlteracao($admin, $espaco->id, ['closing_time' => '16:00']),
        ]);
        [$criacao, $alteracao] = $resultados;

        $reservas = Reservation::query()->where('space_id', $espaco->id)->get();
        $fechamento = substr(Space::query()->find($espaco->id)->getRawOriginal('closing_time'), 0, 5);

        expect([$criacao['status'], $alteracao['status']])->not->toBe([201, 200])
            ->and(Runner::simultaneos($resultados))->toBeTrue();

        if ($criacao['status'] === 201) {
            // A: a reserva 17–18 foi criada primeiro; a alteração para 16:00 viola a reserva e é recusada, horário original mantido.
            expect($alteracao['status'])->toBe(409)
                ->and($alteracao['code'])->toBe('space_hours_conflict')
                ->and($fechamento)->toBe('18:00')
                ->and($reservas)->toHaveCount(1)
                ->and($reservas->first()->status->value)->toBe('confirmed');
            $desfecho = 'A';
        } else {
            // B: a alteração venceu; a criação fica fora do funcionamento (422) e não deixa linha.
            expect($alteracao['status'])->toBe(200)
                ->and($criacao['status'])->toBe(422)
                ->and($criacao['code'])->toBe('validation_failed')
                ->and($fechamento)->toBe('16:00')
                ->and($reservas)->toHaveCount(0);
            $desfecho = 'B';
        }

        expect(Runner::sobreposicoesConfirmadas())->toBe(0);
        $desfechos[$desfecho]++;
        Runner::registrar("criação × alteração de horário (rodada {$rodada})", $resultados, $desfecho);
    }

    expect($desfechos['A'] + $desfechos['B'])->toBe(RODADAS_DE_ESTADO);
})->group('CA-03.6', 'RN-05', 'RN-09');

it('ordem determinística: criação primeiro preserva a reserva na desativação; desativação primeiro rejeita a criação com 409 space_inactive (CA-03.5, RN-02)', function () {
    [, $admin] = Runner::usuarioComToken(admin: true);
    $dia = Runner::diaFuturo();

    // Criação primeiro.
    $espaco = Runner::espaco();
    [$criacao] = Runner::executar([requisicaoDeCriacao($espaco->id, $dia, '10:00', '11:00')]);
    [$desativacao] = Runner::executar([requisicaoDeAlteracao($admin, $espaco->id, ['is_active' => false])]);

    expect([$criacao['status'], $desativacao['status']])->toBe([201, 200])
        ->and(Reservation::query()->where('space_id', $espaco->id)->where('status', 'confirmed')->count())->toBe(1)
        ->and(Space::query()->find($espaco->id)->is_active)->toBeFalse();

    // Desativação primeiro.
    $outro = Runner::espaco();
    [$desativacao] = Runner::executar([requisicaoDeAlteracao($admin, $outro->id, ['is_active' => false])]);
    [$criacao] = Runner::executar([requisicaoDeCriacao($outro->id, $dia, '10:00', '11:00')]);

    expect([$desativacao['status'], $criacao['status'], $criacao['code']])->toBe([200, 409, 'space_inactive'])
        ->and(Reservation::query()->where('space_id', $outro->id)->count())->toBe(0);
})->group('CA-03.5', 'RN-02');

it('ordem determinística: criação primeiro recusa a alteração do horário (409); alteração primeiro recusa a criação (422) (CA-03.6, RN-05)', function () {
    [, $admin] = Runner::usuarioComToken(admin: true);
    $dia = Runner::diaFuturo();

    // Criação primeiro.
    $espaco = Runner::espaco('08:00', '18:00');
    [$criacao] = Runner::executar([requisicaoDeCriacao($espaco->id, $dia, '17:00', '18:00')]);
    [$alteracao] = Runner::executar([requisicaoDeAlteracao($admin, $espaco->id, ['closing_time' => '16:00'])]);

    expect([$criacao['status'], $alteracao['status'], $alteracao['code']])->toBe([201, 409, 'space_hours_conflict'])
        ->and(substr(Space::query()->find($espaco->id)->getRawOriginal('closing_time'), 0, 5))->toBe('18:00')
        ->and(Reservation::query()->where('space_id', $espaco->id)->count())->toBe(1);

    // Alteração primeiro.
    $outro = Runner::espaco('08:00', '18:00');
    [$alteracao] = Runner::executar([requisicaoDeAlteracao($admin, $outro->id, ['closing_time' => '16:00'])]);
    [$criacao] = Runner::executar([requisicaoDeCriacao($outro->id, $dia, '17:00', '18:00')]);

    expect([$alteracao['status'], $criacao['status'], $criacao['code']])->toBe([200, 422, 'validation_failed'])
        ->and(substr(Space::query()->find($outro->id)->getRawOriginal('closing_time'), 0, 5))->toBe('16:00')
        ->and(Reservation::query()->where('space_id', $outro->id)->count())->toBe(0);
})->group('CA-03.6', 'RN-05');
