<?php

use App\Support\BusinessClock;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->relogio = new BusinessClock;
});

afterEach(function () {
    Carbon::setTestNow();
});

it('arredonda 10:15:30 para cima, para 10:16:00', function () {
    $resultado = $this->relogio->ceilToMinute('2027-01-20T10:15:30-03:00');

    expect($resultado->format('H:i:s'))->toBe('10:16:00');
});

it('mantém 10:15:00 quando o instante já está no minuto cheio', function () {
    $resultado = $this->relogio->ceilToMinute('2027-01-20T10:15:00-03:00');

    expect($resultado->format('H:i:s'))->toBe('10:15:00');
});

it('arredonda frações de segundo para o próximo minuto', function () {
    $resultado = $this->relogio->ceilToMinute('2027-01-20T10:15:00.000001-03:00');

    expect($resultado->format('H:i:s'))->toBe('10:16:00');
});

it('normaliza offsets diferentes para o horário local de Fortaleza', function (string $instante) {
    expect($this->relogio->localTime($instante))->toBe('10:00');
})->with([
    'UTC (13:00Z)' => '2027-01-20T13:00:00Z',
    'offset -03:00' => '2027-01-20T10:00:00-03:00',
    'offset +00:00' => '2027-01-20T13:00:00+00:00',
    'offset +02:00' => '2027-01-20T15:00:00+02:00',
]);

it('normaliza um instante para UTC preservando o instante', function () {
    $utc = $this->relogio->toUtc('2027-01-20T09:00:00-03:00');

    expect($utc->format('Y-m-d\TH:i:sP'))->toBe('2027-01-20T12:00:00+00:00');
});

it('usa o dia local na virada de UTC', function () {
    // 01:30Z do dia 21 ainda é 22:30 do dia 20 em Fortaleza.
    expect($this->relogio->localDate('2027-01-21T01:30:00Z'))->toBe('2027-01-20')
        ->and($this->relogio->localDate('2027-01-21T03:00:00Z'))->toBe('2027-01-21');
});

it('calcula os limites do dia local como [00:00, 24:00) em UTC', function () {
    [$inicio, $fim] = $this->relogio->dayBounds('2027-01-20');

    expect($inicio->format('Y-m-d\TH:i:sP'))->toBe('2027-01-20T03:00:00+00:00')
        ->and($fim->format('Y-m-d\TH:i:sP'))->toBe('2027-01-21T03:00:00+00:00');
});

it('converte data e hora locais em um instante UTC', function () {
    $instante = $this->relogio->atLocal('2027-01-20', '08:00');

    expect($instante->format('Y-m-d\TH:i:sP'))->toBe('2027-01-20T11:00:00+00:00');
});

it('obtém o dia local de hoje a partir do relógio mockado', function () {
    Carbon::setTestNow('2027-01-21T02:00:00Z');

    expect($this->relogio->now()->format('Y-m-d\TH:i:sP'))->toBe('2027-01-21T02:00:00+00:00')
        ->and($this->relogio->today())->toBe('2027-01-20');
});
