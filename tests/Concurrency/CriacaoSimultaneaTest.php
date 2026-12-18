<?php

use App\Models\Reservation;
use Tests\Concurrency\Support\ConcurrentRunner as Runner;

/*
| Concorrência real na criação (CA-06.6, RN-09; plano R1 e R10): processos PHP independentes, cada um com a sua conexão,
| pela pilha HTTP completa, largando juntos depois da barreira READY. Dados commitados, sem RefreshDatabase.
*/

/** Dispara $quantidade criações do mesmo espaço e intervalo, cada uma de um usuário diferente. */
function dispararCriacoesIguais(int $quantidade): array
{
    $espaco = Runner::espaco();
    $dia = Runner::diaFuturo();
    $corpo = Runner::corpoDeReserva($espaco->id, $dia, '10:00', '11:00');

    $requisicoes = [];
    $usuarios = [];
    for ($i = 0; $i < $quantidade; $i++) {
        [$usuario, $token] = Runner::usuarioComToken();
        $usuarios[$i] = $usuario->id; // índice da requisição => usuário dono do token
        $requisicoes[] = ['token' => $token, 'method' => 'POST', 'url' => '/api/reservations', 'body' => $corpo];
    }

    return [$espaco, Runner::executar($requisicoes), $usuarios];
}

it('dois processos disputando o mesmo espaço e intervalo obtêm exatamente um 201 e um 409 (CA-06.6, RN-09)', function () {
    [$espaco, $resultados, $usuarios] = dispararCriacoesIguais(2);

    Runner::registrar('2 criações, mesmo espaço e intervalo', $resultados);

    expect(Runner::assinaturas($resultados))->toBe(['201', '409:reservation_conflict'])
        ->and(Runner::simultaneos($resultados))->toBeTrue();

    // Estado persistido, consultado diretamente no PostgreSQL.
    expect(Reservation::query()->count())->toBe(1)
        ->and(Reservation::query()->where('space_id', $espaco->id)->where('status', 'confirmed')->count())->toBe(1)
        ->and(Runner::sobreposicoesConfirmadas())->toBe(0);

    // A reserva persistida pertence ao usuário do processo que recebeu o 201 (índice da requisição => dono do token).
    $vencedor = collect($resultados)->firstWhere('status', 201);
    $persistida = Reservation::query()->first();

    expect($persistida->id)->toBe($vencedor['body']['data']['id'])
        ->and($persistida->user_id)->toBe($usuarios[$vencedor['indice']]);
})->group('CA-06.6', 'RN-09');

it('oito processos disputando o mesmo espaço e intervalo obtêm um 201 e sete 409 (CA-06.6, RN-09)', function () {
    [$espaco, $resultados, $usuarios] = dispararCriacoesIguais(8);

    Runner::registrar('8 criações, mesmo espaço e intervalo', $resultados);

    expect(Runner::assinaturas($resultados))->toBe(['201', ...array_fill(0, 7, '409:reservation_conflict')])
        ->and(Runner::simultaneos($resultados))->toBeTrue();

    expect(Reservation::query()->count())->toBe(1)
        ->and(Reservation::query()->where('space_id', $espaco->id)->where('status', 'confirmed')->count())->toBe(1)
        ->and(Runner::sobreposicoesConfirmadas())->toBe(0);

    // A reserva persistida pertence ao usuário do processo que recebeu o 201 (índice da requisição => dono do token).
    $vencedor = collect($resultados)->firstWhere('status', 201);
    $persistida = Reservation::query()->first();

    expect($persistida->id)->toBe($vencedor['body']['data']['id'])
        ->and($persistida->user_id)->toBe($usuarios[$vencedor['indice']]);
})->group('CA-06.6', 'RN-09');
