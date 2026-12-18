<?php

use App\Models\Reservation;
use App\Support\BusinessClock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concurrency\Support\ConcurrentRunner as Runner;

/*
| Cancelamento duplo simultâneo da mesma reserva (CA-08.4, RN-14; R14): duas requisições reais do mesmo dono disputam a linha.
| A transação do Repository trava a linha da reserva, lê clock_timestamp() uma vez depois do lock e faz o UPDATE condicional.
*/

const RODADAS_DE_CANCELAMENTO = 5;

it('dois cancelamentos simultâneos da mesma reserva resultam em um 200 e um 409 reservation_not_cancellable, com uma única transição (CA-08.4, RN-14)', function () {
    $dia = Runner::diaFuturo();
    $espaco = Runner::espaco();
    [$ana, $token] = Runner::usuarioComToken();

    for ($rodada = 1; $rodada <= RODADAS_DE_CANCELAMENTO; $rodada++) {
        // Reserva futura (dia dinâmico, 10 dias à frente do relógio real do banco), em horário distinto por rodada.
        $hora = sprintf('%02d:00', 7 + $rodada);
        $reserva = Reservation::factory()->for($espaco)->for($ana)->create([
            'starts_at' => (new BusinessClock)->atLocal($dia, $hora),
            'ends_at' => (new BusinessClock)->atLocal($dia, sprintf('%02d:00', 8 + $rodada)),
        ]);

        $antes = DB::selectOne('select clock_timestamp()::text as t')->t;
        $resultados = Runner::executar([
            ['token' => $token, 'method' => 'PATCH', 'url' => "/api/reservations/{$reserva->id}/cancel"],
            ['token' => $token, 'method' => 'PATCH', 'url' => "/api/reservations/{$reserva->id}/cancel"],
        ]);
        $depois = DB::selectOne('select clock_timestamp()::text as t')->t;
        Runner::registrar("cancelamento duplo (rodada {$rodada})", $resultados);

        expect(Runner::assinaturas($resultados))->toBe(['200', '409:reservation_not_cancellable'])
            ->and(Runner::simultaneos($resultados))->toBeTrue();

        // Estado persistido: o registro continua existindo, cancelado uma única vez.
        $linha = DB::table('reservations')->where('id', $reserva->id)->first();
        $dentro = DB::selectOne('select (?::timestamptz <= ?::timestamptz and ?::timestamptz <= ?::timestamptz) as ok, (?::timestamptz = ?::timestamptz) as igual', [$antes, $linha->cancelled_at, $linha->cancelled_at, $depois, $linha->cancelled_at, $linha->updated_at]);

        expect(DB::table('reservations')->where('id', $reserva->id)->count())->toBe(1)
            ->and($linha->status)->toBe('cancelled')
            ->and($linha->cancelled_at)->not->toBeNull()
            ->and($dentro->ok)->toBeTrue()          // cancelled_at lido sob o lock, dentro da janela real da operação
            ->and($dentro->igual)->toBeTrue()       // updated_at = cancelled_at (mesmo instante de referência)
            ->and(Carbon::parse($linha->cancelled_at)->lt(Carbon::parse($linha->starts_at)))->toBeTrue();

        // O cancelled_at preservado é o da operação vencedora: o 200 devolve o mesmo instante gravado.
        $vencedor = collect($resultados)->firstWhere('status', 200);
        $perdedor = collect($resultados)->firstWhere('status', 409);

        expect(Carbon::parse($vencedor['body']['data']['cancelled_at'])->timestamp)->toBe(Carbon::parse($linha->cancelled_at)->timestamp)
            ->and($vencedor['body']['data']['status'])->toBe('cancelled')
            ->and($perdedor['body']['data'] ?? null)->toBeNull();
    }

    expect(Reservation::query()->where('status', 'cancelled')->count())->toBe(RODADAS_DE_CANCELAMENTO)
        ->and(Reservation::query()->count())->toBe(RODADAS_DE_CANCELAMENTO);
})->group('CA-08.4', 'RN-14');
