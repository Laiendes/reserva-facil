<?php

use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Support\Carbon;

/*
| US-05 — Consulta de disponibilidade (GET /api/spaces/{space}/availability?date=).
| Rastreabilidade: CA-05.1 a CA-05.5, RN-05 e RN-07. Tokens Sanctum reais; reservas criadas por factory.
| Tempo congelado em 2027-01-18 09:00 locais (12:00Z), exceto onde indicado.
*/

beforeEach(function () {
    Carbon::setTestNow('2027-01-18T12:00:00Z');
    $this->espaco = Space::factory()->create(['name' => 'Sala Aurora', 'opening_time' => '08:00', 'closing_time' => '18:00']);
    $this->token = tokenDeUsuario($this);
});

afterEach(function () {
    Carbon::setTestNow();
});

function disponibilidade($teste, Space $espaco, ?string $token, string $consulta = '?date=2027-01-20')
{
    return chamarComToken($teste, 'GET', "/api/spaces/{$espaco->id}/availability{$consulta}", $token);
}

function faixas(array $intervalos): array
{
    return array_map(fn (array $i) => substr($i['starts_at'], 11, 5).'-'.substr($i['ends_at'], 11, 5), $intervalos);
}

it('informa funcionamento, ocupados e livres em ordem cronológica, com offset -03:00 (CA-05.1)', function () {
    reservaExistente($this->espaco, '14:00', '15:30');
    reservaExistente($this->espaco, '10:00', '11:00');

    $resposta = disponibilidade($this, $this->espaco, $this->token)->assertOk();

    expect($resposta->json('data.space_id'))->toBe($this->espaco->id)
        ->and($resposta->json('data.date'))->toBe('2027-01-20')
        ->and($resposta->json('data.timezone'))->toBe('America/Fortaleza')
        ->and($resposta->json('data.opening_time'))->toBe('08:00')
        ->and($resposta->json('data.closing_time'))->toBe('18:00')
        ->and(faixas($resposta->json('data.occupied')))->toBe(['10:00-11:00', '14:00-15:30'])
        ->and(faixas($resposta->json('data.free')))->toBe(['08:00-10:00', '11:00-14:00', '15:30-18:00'])
        ->and($resposta->json('data.occupied.0.starts_at'))->toBe('2027-01-20T10:00:00-03:00')
        ->and(array_keys($resposta->json('data')))->toBe(['space_id', 'date', 'timezone', 'opening_time', 'closing_time', 'occupied', 'free']);
});

it('não gera livre entre reservas adjacentes, semântica [início, fim) (CA-05.1, CA-05.3)', function () {
    reservaExistente($this->espaco, '09:00', '10:00');
    reservaExistente($this->espaco, '10:00', '11:00');

    $resposta = disponibilidade($this, $this->espaco, $this->token)->assertOk();

    expect(faixas($resposta->json('data.free')))->toBe(['08:00-09:00', '11:00-18:00']);
});

it('apenas as reservas confirmadas do espaço consultado ocupam intervalos (CA-05.2, RN-07)', function () {
    $outro = Space::factory()->create(['opening_time' => '08:00', 'closing_time' => '18:00']);
    reservaExistente($this->espaco, '10:00', '11:00');
    reservaExistente($this->espaco, '12:00', '13:00', cancelada: true);
    reservaExistente($outro, '15:00', '16:00');

    $resposta = disponibilidade($this, $this->espaco, $this->token)->assertOk();

    expect(faixas($resposta->json('data.occupied')))->toBe(['10:00-11:00'])
        ->and(faixas($resposta->json('data.free')))->toBe(['08:00-10:00', '11:00-18:00']);
});

it('reserva cancelada não bloqueia o horário (CA-05.2, RN-07)', function () {
    reservaExistente($this->espaco, '08:00', '18:00', cancelada: true);

    $resposta = disponibilidade($this, $this->espaco, $this->token)->assertOk();

    expect($resposta->json('data.occupied'))->toBe([])
        ->and(faixas($resposta->json('data.free')))->toBe(['08:00-18:00']);
});

it('na virada de dia UTC, a reserva aparece no dia local 20 e não no dia local 21 (CA-05.1, CA-05.2)', function () {
    $noturno = Space::factory()->create(['opening_time' => '08:00', 'closing_time' => '23:00']);
    // 21:30–22:30 locais do dia 20 = 00:30Z–01:30Z do dia 21: os dois instantes caem no dia 21 em UTC.
    $reserva = reservaExistente($noturno, '21:30', '22:30', '2027-01-20');
    reservaExistente($noturno, '10:00', '11:00', '2027-01-19');
    reservaExistente($noturno, '10:00', '11:00', '2027-01-22');

    expect($reserva->starts_at->utc()->format('Y-m-d'))->toBe('2027-01-21')
        ->and($reserva->ends_at->utc()->format('Y-m-d'))->toBe('2027-01-21');

    $dia20 = disponibilidade($this, $noturno, $this->token, '?date=2027-01-20')->assertOk();
    $dia21 = disponibilidade($this, $noturno, $this->token, '?date=2027-01-21')->assertOk();

    expect(faixas($dia20->json('data.occupied')))->toBe(['21:30-22:30'])
        ->and(faixas($dia20->json('data.free')))->toBe(['08:00-21:30', '22:30-23:00'])
        ->and($dia21->json('data.occupied'))->toBe([])
        ->and(faixas($dia21->json('data.free')))->toBe(['08:00-23:00']);
});

it('revalida no Service que a data não ficou no passado se o dia virou depois da validação do Request (CA-05.1, CA-05.4)', function () {
    // O Request enxerga "hoje" = 18/01 e aceita a data; quando o Service lê o instante único, já é 19/01 local.
    $this->app->instance(BusinessClock::class, new class extends BusinessClock
    {
        public function today(): string
        {
            return '2027-01-18';
        }

        public function now(): Carbon
        {
            return Carbon::parse('2027-01-19T03:00:30Z')->utc(); // 00:00:30 locais de 19/01
        }
    });

    $resposta = disponibilidade($this, $this->espaco, $this->token, '?date=2027-01-18')->assertStatus(422);

    expect($resposta->json('code'))->toBe('validation_failed')
        ->and($resposta->json('errors'))->toHaveKey('date');
});

it('o mesmo instante de referência alimenta a regra de passado e o cálculo de hoje (CA-05.1, CA-05.4)', function () {
    $this->app->instance(BusinessClock::class, new class extends BusinessClock
    {
        public function now(): Carbon
        {
            return Carbon::parse('2027-01-18T13:15:30Z')->utc(); // 10:15:30 locais
        }
    });

    $resposta = disponibilidade($this, $this->espaco, $this->token, '?date=2027-01-18')->assertOk();

    expect(faixas($resposta->json('data.free')))->toBe(['10:16-18:00']);
});

it('em dia sem reservas, todo o funcionamento é livre (CA-05.3)', function () {
    $resposta = disponibilidade($this, $this->espaco, $this->token)->assertOk();

    expect($resposta->json('data.occupied'))->toBe([])
        ->and(faixas($resposta->json('data.free')))->toBe(['08:00-18:00']);
});

it('com o dia totalmente ocupado, a lista de livres é vazia (CA-05.3)', function () {
    reservaExistente($this->espaco, '08:00', '13:00');
    reservaExistente($this->espaco, '13:00', '18:00');

    $resposta = disponibilidade($this, $this->espaco, $this->token)->assertOk();

    expect($resposta->json('data.free'))->toBe([])
        ->and($resposta->json('data.occupied'))->toHaveCount(2);
});

it('hoje: exclui o tempo passado e arredonda 10:15:30 para 10:16 (CA-05.1, CA-05.3)', function () {
    Carbon::setTestNow('2027-01-18T13:15:30Z'); // 10:15:30 locais
    reservaExistente($this->espaco, '12:00', '13:00', '2027-01-18');

    $resposta = disponibilidade($this, $this->espaco, $this->token, '?date=2027-01-18')->assertOk();

    expect(faixas($resposta->json('data.free')))->toBe(['10:16-12:00', '13:00-18:00'])
        ->and($resposta->json('data.free.0.starts_at'))->toBe('2027-01-18T10:16:00-03:00');
});

it('hoje: às 10:15:00 exatos não há arredondamento (CA-05.1)', function () {
    Carbon::setTestNow('2027-01-18T13:15:00Z');

    $resposta = disponibilidade($this, $this->espaco, $this->token, '?date=2027-01-18')->assertOk();

    expect(faixas($resposta->json('data.free')))->toBe(['10:15-18:00']);
});

it('hoje: após o fechamento não há livres, e a data ainda é aceita (CA-05.3)', function () {
    Carbon::setTestNow('2027-01-18T22:00:00Z'); // 19:00 locais

    $resposta = disponibilidade($this, $this->espaco, $this->token, '?date=2027-01-18')->assertOk();

    expect($resposta->json('data.free'))->toBe([]);
});

it('hoje é definido pelo dia local, não pelo dia UTC (CA-05.4)', function () {
    Carbon::setTestNow('2027-01-19T01:30:00Z'); // 18/01 22:30 locais; em UTC já é dia 19

    disponibilidade($this, $this->espaco, $this->token, '?date=2027-01-18')->assertOk();
    disponibilidade($this, $this->espaco, $this->token, '?date=2027-01-17')->assertStatus(422);
});

it('rejeita data ausente, inválida ou passada com 422 e o campo date (CA-05.4)', function (string $consulta) {
    $resposta = disponibilidade($this, $this->espaco, $this->token, $consulta)->assertStatus(422);

    expect($resposta->json('code'))->toBe('validation_failed')
        ->and($resposta->json('errors'))->toHaveKey('date');
})->with([
    'ausente' => [''],
    'vazia' => ['?date='],
    'passada' => ['?date=2027-01-17'],
    'texto livre' => ['?date=amanha'],
    'dia inexistente' => ['?date=2027-02-30'],
    'mês inexistente' => ['?date=2027-13-01'],
    'formato brasileiro' => ['?date=20/01/2027'],
    'sem zeros' => ['?date=2027-1-20'],
    'com horário' => ['?date=2027-01-20T10:00:00-03:00'],
    'vetor' => ['?date[]=2027-01-20'],
    'ano com 5 dígitos' => ['?date=12027-01-20'],
]);

it('responde 404 para espaço inexistente, para comum e para administrador (CA-05.4)', function () {
    $semEspaco = fn (?string $token) => chamarComToken($this, 'GET', '/api/spaces/999999/availability?date=2027-01-20', $token);

    $semEspaco($this->token)->assertNotFound()->assertJsonPath('code', 'not_found');
    $semEspaco(tokenDeAdmin($this))->assertNotFound()->assertJsonPath('code', 'not_found');
});

it('responde 404 para identificadores fora do intervalo ou não numéricos (CA-05.4)', function (string $id) {
    chamarComToken($this, 'GET', "/api/spaces/{$id}/availability?date=2027-01-20", $this->token)->assertNotFound()->assertJsonPath('code', 'not_found');
})->with(['zero' => ['0'], 'maior que bigint' => ['9223372036854775808'], 'texto' => ['abc']]);

it('espaço inativo: 404 para o usuário comum e 409 space_inactive para o administrador (CA-05.4)', function () {
    $inativo = Space::factory()->inactive()->create();

    disponibilidade($this, $inativo, $this->token)->assertNotFound()->assertJsonPath('code', 'not_found');

    $admin = disponibilidade($this, $inativo, tokenDeAdmin($this))->assertStatus(409);

    expect($admin->json('code'))->toBe('space_inactive');
});

it('administrador consulta espaço ativo normalmente (CA-05.1)', function () {
    reservaExistente($this->espaco, '10:00', '11:00');

    $resposta = disponibilidade($this, $this->espaco, tokenDeAdmin($this))->assertOk();

    expect(faixas($resposta->json('data.occupied')))->toBe(['10:00-11:00']);
});

it('nunca revela dados do responsável pelas reservas, nem de outras pessoas (CA-05.4)', function () {
    $bruno = User::factory()->create(['name' => 'Bruno Sigiloso', 'email' => 'bruno.sigiloso@example.test']);
    reservaExistente($this->espaco, '10:00', '11:00', usuario: $bruno);

    foreach ([$this->token, tokenDeAdmin($this)] as $token) {
        $resposta = disponibilidade($this, $this->espaco, $token)->assertOk();

        expect($resposta->getContent())->not->toContain('Bruno')->not->toContain('sigiloso')->not->toContain('@')
            ->and(array_keys($resposta->json('data.occupied.0')))->toBe(['starts_at', 'ends_at']);
    }
});

it('exige autenticação, com 401 padronizado, também para token inválido (CA-05.4)', function () {
    disponibilidade($this, $this->espaco, null)->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
    disponibilidade($this, $this->espaco, '999|invalido')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
});

it('a consulta não grava dados nem altera reservas (CA-05.5)', function () {
    reservaExistente($this->espaco, '10:00', '11:00');
    $antes = DB::table('reservations')->get()->map(fn ($l) => (array) $l)->all();

    disponibilidade($this, $this->espaco, $this->token)->assertOk();
    disponibilidade($this, $this->espaco, tokenDeAdmin($this, 'adm2@example.test'))->assertOk();

    expect(DB::table('reservations')->get()->map(fn ($l) => (array) $l)->all())->toBe($antes);
});

it('é uma fotografia: horário livre na consulta é revalidado na criação e pode dar conflito (CA-05.5)', function () {
    $bruno = tokenDeUsuario($this, 'bruno@example.test');

    $consulta = disponibilidade($this, $this->espaco, $this->token)->assertOk();
    expect(faixas($consulta->json('data.free')))->toBe(['08:00-18:00']);

    // Outra pessoa reserva o horário que a consulta mostrava como livre.
    enviarComToken($this, 'POST', '/api/reservations', $bruno, corpoDeReserva($this->espaco, '10:00', '11:00'))->assertCreated();

    // A criação não confia na consulta anterior.
    enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($this->espaco, '10:00', '11:00'))
        ->assertStatus(409)->assertJsonPath('code', 'reservation_conflict');

    expect(Reservation::query()->count())->toBe(1);
});

it('a consulta posterior reflete a reserva criada depois da primeira (CA-05.5)', function () {
    enviarComToken($this, 'POST', '/api/reservations', $this->token, corpoDeReserva($this->espaco, '10:00', '11:00'))->assertCreated();

    $resposta = disponibilidade($this, $this->espaco, $this->token)->assertOk();

    expect(faixas($resposta->json('data.occupied')))->toBe(['10:00-11:00']);
});
