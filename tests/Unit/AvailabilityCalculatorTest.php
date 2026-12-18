<?php

use App\Support\AvailabilityCalculator;
use App\Support\BusinessClock;
use Illuminate\Support\Carbon;

/*
| US-05 — Cálculo puro de intervalos ocupados e livres, semântica [início, fim).
| Rastreabilidade: CA-05.1 e CA-05.3. Dia 2027-01-20 (America/Fortaleza); funcionamento 08:00–18:00.
*/

beforeEach(function () {
    $this->relogio = new BusinessClock;
    $this->calculadora = new AvailabilityCalculator($this->relogio);
});

function ocupacao(string $inicio, string $fim, string $dia = '2027-01-20'): array
{
    $relogio = new BusinessClock;

    return [$relogio->atLocal($dia, $inicio), $relogio->atLocal($dia, $fim)];
}

/** Converte os intervalos para "HH:MM-HH:MM" locais, para comparar de forma legível. */
function texto(array $intervalos): array
{
    $relogio = new BusinessClock;

    return array_map(fn (array $i) => $relogio->localTime($i['starts_at']).'-'.$relogio->localTime($i['ends_at']), $intervalos);
}

function calcular($teste, array $reservas, string $agora = '2027-01-10T12:00:00Z', string $dia = '2027-01-20', string $abre = '08:00', string $fecha = '18:00'): array
{
    return $teste->calculadora->calculate($dia, $abre, $fecha, $reservas, Carbon::parse($agora));
}

it('devolve todo o funcionamento como livre em um dia sem reservas (CA-05.3)', function () {
    $resultado = calcular($this, []);

    expect($resultado['occupied'])->toBe([])
        ->and(texto($resultado['free']))->toBe(['08:00-18:00']);
});

it('calcula os livres entre reservas, sem sobreposição e em ordem cronológica (CA-05.1)', function () {
    $resultado = calcular($this, [ocupacao('10:00', '11:00'), ocupacao('14:00', '15:30')]);

    expect(texto($resultado['occupied']))->toBe(['10:00-11:00', '14:00-15:30'])
        ->and(texto($resultado['free']))->toBe(['08:00-10:00', '11:00-14:00', '15:30-18:00']);
});

it('ordena as ocupações mesmo quando recebidas fora de ordem (CA-05.1)', function () {
    $resultado = calcular($this, [ocupacao('14:00', '15:00'), ocupacao('09:00', '10:00')]);

    expect(texto($resultado['occupied']))->toBe(['09:00-10:00', '14:00-15:00'])
        ->and(texto($resultado['free']))->toBe(['08:00-09:00', '10:00-14:00', '15:00-18:00']);
});

it('não cria livres de duração zero entre reservas adjacentes (CA-05.3)', function () {
    $resultado = calcular($this, [ocupacao('08:00', '09:00'), ocupacao('09:00', '10:00'), ocupacao('10:00', '11:00')]);

    expect(texto($resultado['occupied']))->toBe(['08:00-09:00', '09:00-10:00', '10:00-11:00'])
        ->and(texto($resultado['free']))->toBe(['11:00-18:00']);
});

it('devolve livres vazios quando o dia está totalmente ocupado (CA-05.3)', function () {
    $resultado = calcular($this, [ocupacao('08:00', '12:00'), ocupacao('12:00', '18:00')]);

    expect($resultado['free'])->toBe([])
        ->and(texto($resultado['occupied']))->toBe(['08:00-12:00', '12:00-18:00']);
});

it('não gera livre nas bordas quando a reserva encosta na abertura e no fechamento (CA-05.3)', function () {
    $resultado = calcular($this, [ocupacao('08:00', '09:00'), ocupacao('17:00', '18:00')]);

    expect(texto($resultado['free']))->toBe(['09:00-17:00']);
});

it('mantém livre de 1 minuto, a menor duração possível (CA-05.3)', function () {
    $resultado = calcular($this, [ocupacao('08:00', '12:00'), ocupacao('12:01', '18:00')]);

    expect(texto($resultado['free']))->toBe(['12:00-12:01']);
});

it('para hoje, arredonda o instante atual 10:15:30 para cima, para 10:16 (CA-05.1)', function () {
    $resultado = calcular($this, [], agora: '2027-01-20T13:15:30Z', dia: '2027-01-20'); // 10:15:30 locais

    expect(texto($resultado['free']))->toBe(['10:16-18:00']);
});

it('para hoje, não arredonda quando o instante atual é 10:15:00 exatos (CA-05.1)', function () {
    $resultado = calcular($this, [], agora: '2027-01-20T13:15:00Z', dia: '2027-01-20');

    expect(texto($resultado['free']))->toBe(['10:15-18:00']);
});

it('para hoje, exclui o tempo passado e respeita as reservas existentes (CA-05.1, CA-05.3)', function () {
    $resultado = calcular($this, [ocupacao('09:00', '10:00'), ocupacao('11:00', '12:00')], agora: '2027-01-20T13:15:30Z');

    expect(texto($resultado['occupied']))->toBe(['09:00-10:00', '11:00-12:00'])
        ->and(texto($resultado['free']))->toBe(['10:16-11:00', '12:00-18:00']);
});

it('para hoje, uma reserva em andamento empurra o primeiro livre para o seu fim (CA-05.1)', function () {
    $resultado = calcular($this, [ocupacao('10:00', '11:00')], agora: '2027-01-20T13:15:30Z');

    expect(texto($resultado['free']))->toBe(['11:00-18:00']);
});

it('para hoje antes da abertura, o funcionamento inteiro continua livre (CA-05.1)', function () {
    $resultado = calcular($this, [], agora: '2027-01-20T09:00:00Z'); // 06:00 locais

    expect(texto($resultado['free']))->toBe(['08:00-18:00']);
});

it('para hoje após o fechamento, não há livres (CA-05.3)', function (string $agora) {
    $resultado = calcular($this, [], agora: $agora);

    expect($resultado['free'])->toBe([]);
})->with([
    'depois das 18:00' => ['2027-01-20T21:30:00Z'], // 18:30 locais
    'exatamente às 18:00' => ['2027-01-20T21:00:00Z'],
    '17:59:30 arredonda para 18:00, sem duração' => ['2027-01-20T20:59:30Z'],
]);

it('não aplica o relógio quando a data consultada é futura (CA-05.1)', function () {
    $resultado = calcular($this, [], agora: '2027-01-19T20:00:00Z', dia: '2027-01-20'); // ontem 17:00 locais

    expect(texto($resultado['free']))->toBe(['08:00-18:00']);
});

it('usa o dia local, e não o dia em UTC, para decidir se a data é hoje (CA-05.1)', function () {
    // 2027-01-21T01:30:00Z = 20/01 22:30 locais: ainda é "hoje" 20/01, e já passou do fechamento.
    $resultado = calcular($this, [], agora: '2027-01-21T01:30:00Z', dia: '2027-01-20');

    expect($resultado['free'])->toBe([]);
});
