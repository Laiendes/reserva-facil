<?php

use App\Models\Reservation;
use Tests\Concurrency\Support\ConcurrentRunner as Runner;

/*
| Criações simultâneas que NÃO conflitam devem ter sucesso: o lock do espaço serializa, mas não rejeita (CA-06.5, CA-06.6).
| Intervalos [início, fim): 10–11 e 11–12 são adjacentes. O lock é por espaço: espaços distintos não se bloqueiam.
*/

it('reservas adjacentes simultâneas (10–11 e 11–12) são ambas confirmadas com 201 (CA-06.5, CA-06.6)', function () {
    $espaco = Runner::espaco();
    $dia = Runner::diaFuturo();

    $requisicoes = [];
    foreach ([['10:00', '11:00'], ['11:00', '12:00']] as [$inicio, $fim]) {
        [, $token] = Runner::usuarioComToken();
        $requisicoes[] = ['token' => $token, 'method' => 'POST', 'url' => '/api/reservations', 'body' => Runner::corpoDeReserva($espaco->id, $dia, $inicio, $fim)];
    }

    $resultados = Runner::executar($requisicoes);
    Runner::registrar('2 criações adjacentes (10–11 e 11–12)', $resultados);

    expect(Runner::assinaturas($resultados))->toBe(['201', '201'])
        ->and(Runner::simultaneos($resultados))->toBeTrue();

    expect(Reservation::query()->where('space_id', $espaco->id)->where('status', 'confirmed')->count())->toBe(2)
        ->and(Runner::sobreposicoesConfirmadas())->toBe(0);
})->group('CA-06.5', 'CA-06.6');

it('reservas de espaços distintos no mesmo intervalo, simultâneas, são ambas confirmadas com 201 (CA-06.5, CA-06.6)', function () {
    $dia = Runner::diaFuturo();
    $espacos = [Runner::espaco(), Runner::espaco()];

    $requisicoes = [];
    foreach ($espacos as $espaco) {
        [, $token] = Runner::usuarioComToken();
        $requisicoes[] = ['token' => $token, 'method' => 'POST', 'url' => '/api/reservations', 'body' => Runner::corpoDeReserva($espaco->id, $dia, '10:00', '11:00')];
    }

    $resultados = Runner::executar($requisicoes);
    Runner::registrar('2 criações, espaços distintos, mesmo intervalo', $resultados);

    expect(Runner::assinaturas($resultados))->toBe(['201', '201'])
        ->and(Runner::simultaneos($resultados))->toBeTrue();

    foreach ($espacos as $espaco) {
        expect(Reservation::query()->where('space_id', $espaco->id)->where('status', 'confirmed')->count())->toBe(1);
    }

    expect(Reservation::query()->count())->toBe(2)
        ->and(Runner::sobreposicoesConfirmadas())->toBe(0);
})->group('CA-06.5', 'CA-06.6');
