<?php

use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use App\Repositories\ReservationRepository;

/*
| US-08 — Cancelamento atômico no Repository (R14), com o relógio real do banco.
| Rastreabilidade: CA-08.1, CA-08.4 e RN-14. Margens grandes: a fronteira de milissegundos não é testada aqui,
| e a corrida real entre processos é provada na Fase 14.
*/

beforeEach(function () {
    $this->espaco = Space::factory()->create(['opening_time' => '00:00', 'closing_time' => '23:59']);
    $this->ana = User::factory()->create();
    $this->repositorio = app(ReservationRepository::class);
});

function relogioDoBanco(): string
{
    return DB::selectOne('select clock_timestamp()::text as agora')->agora;
}

it('registra cancelled_at entre o instante anterior à chamada e o posterior, com o mesmo valor em updated_at (CA-08.1, RN-14)', function () {
    $reserva = Reservation::factory()->for($this->espaco)->for($this->ana)->create([
        'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(),
    ]);

    $antes = DB::selectOne('select clock_timestamp() as agora')->agora;
    $resultado = $this->repositorio->cancelIfEligible($reserva->id);
    $depois = DB::selectOne('select clock_timestamp() as agora')->agora;

    $linha = DB::table('reservations')->where('id', $reserva->id)->first();
    $comparacao = DB::selectOne(
        'select (?::timestamptz <= ?::timestamptz and ?::timestamptz <= ?::timestamptz) as dentro, (?::timestamptz = ?::timestamptz) as igual',
        [$antes, $linha->cancelled_at, $linha->cancelled_at, $depois, $linha->cancelled_at, $linha->updated_at],
    );

    expect($resultado)->not->toBeNull()
        ->and($resultado->status->value)->toBe('cancelled')
        ->and($resultado->relationLoaded('space'))->toBeTrue()
        ->and($linha->status)->toBe('cancelled')
        ->and($comparacao->dentro)->toBeTrue()
        ->and($comparacao->igual)->toBeTrue();
});

it('não altera reserva já iniciada e devolve vazio (CA-08.4, RN-14)', function () {
    $reserva = Reservation::factory()->for($this->espaco)->for($this->ana)->create([
        'starts_at' => now()->subMinutes(30), 'ends_at' => now()->addMinutes(30),
    ]);
    $antes = DB::table('reservations')->where('id', $reserva->id)->first();

    expect($this->repositorio->cancelIfEligible($reserva->id))->toBeNull()
        ->and(DB::table('reservations')->where('id', $reserva->id)->first())->toEqual($antes);
});

it('não altera reserva passada nem já cancelada, e não existente devolve vazio (CA-08.4)', function () {
    $passada = Reservation::factory()->for($this->espaco)->for($this->ana)->create([
        'starts_at' => now()->subDays(2), 'ends_at' => now()->subDays(2)->addHour(),
    ]);
    $cancelada = Reservation::factory()->for($this->espaco)->for($this->ana)->cancelled()->create([
        'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(),
    ]);
    $antes = DB::table('reservations')->orderBy('id')->get()->all();

    expect($this->repositorio->cancelIfEligible($passada->id))->toBeNull()
        ->and($this->repositorio->cancelIfEligible($cancelada->id))->toBeNull()
        ->and($this->repositorio->cancelIfEligible(999999))->toBeNull()
        ->and(DB::table('reservations')->orderBy('id')->get()->all())->toEqual($antes);
});

it('a segunda chamada não sobrescreve cancelled_at (CA-08.4)', function () {
    $reserva = Reservation::factory()->for($this->espaco)->for($this->ana)->create([
        'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(),
    ]);

    $this->repositorio->cancelIfEligible($reserva->id);
    $primeiro = DB::table('reservations')->where('id', $reserva->id)->value('cancelled_at');

    expect($this->repositorio->cancelIfEligible($reserva->id))->toBeNull()
        ->and(DB::table('reservations')->where('id', $reserva->id)->value('cancelled_at'))->toBe($primeiro);
});

it('trava a linha, lê clock_timestamp() uma única vez depois do lock e só então atualiza, com o mesmo instante (R14)', function () {
    $reserva = Reservation::factory()->for($this->espaco)->for($this->ana)->create([
        'starts_at' => now()->addDays(2), 'ends_at' => now()->addDays(2)->addHour(),
    ]);

    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->repositorio->cancelIfEligible($reserva->id);
    $consultas = collect(DB::getQueryLog())->map(fn ($q) => ['sql' => strtolower($q['query']), 'bindings' => $q['bindings']])->values();

    $trava = $consultas->search(fn ($q) => str_contains($q['sql'], 'from "reservations"') && str_contains($q['sql'], 'for update'));
    $relogios = $consultas->filter(fn ($q) => str_contains($q['sql'], 'clock_timestamp()'));
    $atualizacao = $consultas->search(fn ($q) => str_starts_with($q['sql'], 'update "reservations"'));

    expect($trava)->not->toBeFalse()
        ->and($relogios)->toHaveCount(1)
        ->and($relogios->keys()->first())->toBeGreaterThan($trava)
        ->and($atualizacao)->toBeGreaterThan($relogios->keys()->first());

    // O mesmo instante (texto, com microssegundos e offset) em cancelled_at, updated_at e na condição starts_at.
    $ligacoes = collect($consultas[$atualizacao]['bindings'])->filter(fn ($b) => is_string($b) && preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\.\d{1,6}[+-]\d{2}/', $b));

    expect($ligacoes->unique())->toHaveCount(1)
        ->and($ligacoes)->toHaveCount(3);
});

it('o método de cancelamento não usa now(), NOW() nem CURRENT_TIMESTAMP, e lê o relógio uma só vez (R14)', function () {
    $metodo = new ReflectionMethod(ReservationRepository::class, 'cancelIfEligible');
    $linhas = file($metodo->getFileName());
    $fonte = implode('', array_slice($linhas, $metodo->getStartLine() - 1, $metodo->getEndLine() - $metodo->getStartLine() + 1));
    $semComentarios = preg_replace(['#/\*.*?\*/#s', '#//[^\n]*#'], '', $fonte);

    expect(preg_match('/\bnow\s*\(|CURRENT_TIMESTAMP|statement_timestamp|transaction_timestamp/i', $semComentarios))->toBe(0)
        ->and(substr_count($semComentarios, 'clock_timestamp()'))->toBe(1);
});
