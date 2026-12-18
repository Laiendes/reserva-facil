<?php

use App\Models\Reservation;
use Illuminate\Support\Carbon;
use Tests\Concurrency\Support\ConcurrentRunner as Runner;

/*
| Sobreposição parcial e intervalo contido, disputados de verdade (CA-06.6, RN-06, RN-09; R10).
| Sem conflito prévio: a decisão é do lock do espaço + Exclusion Constraint, não de uma checagem em memória.
*/

it('dois processos disputando intervalos :dataset obtêm exatamente um 201 e um 409, sem sobreposição no banco (CA-06.6, RN-06, RN-09)', function (string $descricao, array $primeiro, array $segundo) {
    $espaco = Runner::espaco();
    $dia = Runner::diaFuturo();

    $requisicoes = [];
    foreach ([$primeiro, $segundo] as [$inicio, $fim]) {
        [, $token] = Runner::usuarioComToken();
        $requisicoes[] = ['token' => $token, 'method' => 'POST', 'url' => '/api/reservations', 'body' => Runner::corpoDeReserva($espaco->id, $dia, $inicio, $fim)];
    }

    expect(Reservation::query()->count())->toBe(0);

    $resultados = Runner::executar($requisicoes);
    Runner::registrar("2 criações, intervalos {$descricao}", $resultados);

    expect(Runner::assinaturas($resultados))->toBe(['201', '409:reservation_conflict'])
        ->and(Runner::simultaneos($resultados))->toBeTrue();

    expect(Reservation::query()->count())->toBe(1)
        ->and(Reservation::query()->where('status', 'confirmed')->count())->toBe(1)
        ->and(Runner::sobreposicoesConfirmadas())->toBe(0);

    // A linha persistida é exatamente a do processo que recebeu o 201.
    $vencedor = collect($resultados)->firstWhere('status', 201);
    $persistida = Reservation::query()->first();

    expect($persistida->id)->toBe($vencedor['body']['data']['id'])
        ->and($persistida->starts_at->equalTo(Carbon::parse($vencedor['body']['data']['starts_at'])))->toBeTrue();
})->with([
    'parcialmente sobrepostos (10:00–11:00 × 10:30–11:30)' => ['parcialmente sobrepostos', ['10:00', '11:00'], ['10:30', '11:30']],
    'contido (10:00–11:00 × 10:15–10:45)' => ['com um contido no outro', ['10:00', '11:00'], ['10:15', '10:45']],
])->group('CA-06.6', 'RN-06', 'RN-09');
