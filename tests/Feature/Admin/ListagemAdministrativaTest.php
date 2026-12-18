<?php

use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use Illuminate\Support\Carbon;

/*
| US-09 — Listagem administrativa (GET /api/admin/reservations). Rastreabilidade: CA-09.1 e CA-09.4.
| Tokens Sanctum reais; reservas por factory. A listagem pessoal da US-07 permanece inalterada.
*/

beforeEach(function () {
    Carbon::setTestNow('2027-01-18T12:00:00Z');
    $this->aurora = Space::factory()->create(['name' => 'Sala Aurora', 'opening_time' => '00:00', 'closing_time' => '23:59']);
    $this->inativo = Space::factory()->inactive()->create(['name' => 'Auditório Antigo', 'opening_time' => '00:00', 'closing_time' => '23:59']);
    $this->ana = User::factory()->create(['name' => 'Ana Souza', 'email' => 'ana@example.test']);
    $this->bruno = User::factory()->create(['name' => 'Bruno Lima', 'email' => 'bruno@example.test']);
    $this->token = tokenDeAdmin($this);
});

afterEach(function () {
    Carbon::setTestNow();
});

function listarAdmin($teste, ?string $token, string $consulta = '')
{
    return chamarComToken($teste, 'GET', "/api/admin/reservations{$consulta}", $token);
}

it('lista reservas de todos os responsáveis e espaços, inclusive canceladas e de espaços inativos (CA-09.1)', function () {
    $r1 = reservaExistente($this->aurora, '10:00', '11:00', '2027-01-25', usuario: $this->ana);
    $r2 = reservaExistente($this->aurora, '12:00', '13:00', '2027-01-25', cancelada: true, usuario: $this->bruno);
    $r3 = reservaExistente($this->inativo, '10:00', '11:00', '2027-01-26', usuario: $this->bruno);
    $r4 = reservaExistente($this->aurora, '10:00', '11:00', '2027-01-10', usuario: $this->ana); // passada

    $resposta = listarAdmin($this, $this->token)->assertOk();

    expect(collect($resposta->json('data'))->pluck('id')->all())->toBe([$r3->id, $r2->id, $r1->id, $r4->id])
        ->and($resposta->json('meta.total'))->toBe(4)
        ->and(collect($resposta->json('data'))->pluck('status')->all())->toBe(['confirmed', 'cancelled', 'confirmed', 'confirmed']);
});

it('identifica o responsável apenas com id, nome e e-mail, sem segredos (CA-09.1)', function () {
    reservaExistente($this->aurora, '10:00', '11:00', '2027-01-25', usuario: $this->ana);
    emitirToken($this, 'ana@example.test'); // cria um token da Ana: não pode vazar

    $resposta = listarAdmin($this, $this->token)->assertOk();
    $item = $resposta->json('data.0');

    expect($item['user'])->toBe(['id' => $this->ana->id, 'name' => 'Ana Souza', 'email' => 'ana@example.test'])
        ->and(array_keys($item))->toBe(['id', 'space', 'starts_at', 'ends_at', 'status', 'created_at', 'cancelled_at', 'user'])
        ->and($item['space'])->toBe(['id' => $this->aurora->id, 'name' => 'Sala Aurora'])
        ->and($item['starts_at'])->toBe('2027-01-25T10:00:00-03:00')
        ->and($resposta->getContent())->not->toContain('password')->not->toContain('token')->not->toContain('remember')->not->toContain('role');
});

it('identifica o responsável também nas reservas canceladas e nas de espaço inativo (CA-09.1)', function () {
    reservaExistente($this->inativo, '10:00', '11:00', '2027-01-25', cancelada: true, usuario: $this->bruno);

    $resposta = listarAdmin($this, $this->token)->assertOk();

    expect($resposta->json('data.0.status'))->toBe('cancelled')
        ->and($resposta->json('data.0.cancelled_at'))->toEndWith('-03:00')
        ->and($resposta->json('data.0.user.email'))->toBe('bruno@example.test')
        ->and($resposta->json('data.0.space.name'))->toBe('Auditório Antigo');
});

it('pagina com meta no contrato, sem links, e ordena por início decrescente com desempate por id decrescente (CA-09.1)', function () {
    $a = reservaExistente($this->aurora, '10:00', '11:00', '2027-02-01', cancelada: true, usuario: $this->ana);
    $b = reservaExistente($this->aurora, '10:00', '11:00', '2027-02-01', cancelada: true, usuario: $this->bruno);
    $c = reservaExistente($this->aurora, '09:00', '10:00', '2027-02-01', usuario: $this->ana);
    $d = reservaExistente($this->aurora, '10:00', '11:00', '2027-02-02', usuario: $this->ana);

    $pagina1 = listarAdmin($this, $this->token, '?per_page=2')->assertOk();
    $pagina2 = listarAdmin($this, $this->token, '?per_page=2&page=2')->assertOk();

    expect(array_keys($pagina1->json()))->toBe(['data', 'meta'])
        ->and($pagina1->json('meta'))->toBe(['current_page' => 1, 'per_page' => 2, 'total' => 4, 'last_page' => 2])
        ->and(collect($pagina1->json('data'))->pluck('id')->all())->toBe([$d->id, $b->id])
        ->and(collect($pagina2->json('data'))->pluck('id')->all())->toBe([$a->id, $c->id]);
});

it('usa 15 por página por padrão e aceita page no máximo 2147483647 (CA-09.1)', function () {
    Reservation::factory()->count(20)->for($this->ana)->for($this->aurora)->cancelled()->create();

    $padrao = listarAdmin($this, $this->token)->assertOk();
    $ultimo = listarAdmin($this, $this->token, '?page=2147483647&per_page=100')->assertOk();

    expect($padrao->json('data'))->toHaveCount(15)
        ->and($padrao->json('meta'))->toBe(['current_page' => 1, 'per_page' => 15, 'total' => 20, 'last_page' => 2])
        ->and($ultimo->json('data'))->toBe([]);
});

it('rejeita paginação inválida com 422 (CA-09.1)', function (string $consulta, string $campo) {
    $resposta = listarAdmin($this, $this->token, $consulta)->assertStatus(422);

    expect($resposta->json('errors'))->toHaveKey($campo);
})->with([
    'page zero' => ['?page=0', 'page'],
    'page acima do máximo' => ['?page=2147483648', 'page'],
    'page texto' => ['?page=abc', 'page'],
    'per_page zero' => ['?per_page=0', 'per_page'],
    'per_page 101' => ['?per_page=101', 'per_page'],
    'per_page vetor' => ['?per_page[]=5', 'per_page'],
]);

it('a lista vazia é uma resposta válida (CA-09.1)', function () {
    $resposta = listarAdmin($this, $this->token)->assertOk();

    expect($resposta->json('data'))->toBe([])->and($resposta->json('meta.total'))->toBe(0);
});

it('carrega espaço e responsável antecipadamente, sem consulta por reserva (CA-09.1)', function () {
    $consultas = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        listarAdmin($this, $this->token)->assertOk();

        return count(DB::getQueryLog());
    };

    listarAdmin($this, $this->token)->assertOk(); // aquece
    Reservation::factory()->count(2)->for($this->ana)->for($this->aurora)->cancelled()->create();
    $com2 = $consultas();

    foreach ([$this->bruno, $this->ana] as $usuario) {
        Reservation::factory()->count(5)->for($usuario)->for($this->inativo)->cancelled()->create();
    }
    $com12 = $consultas();

    expect($com12)->toBe($com2);
});

it('nega a listagem ao usuário comum com 403 padronizado (CA-09.4)', function () {
    reservaExistente($this->aurora, '10:00', '11:00', '2027-01-25', usuario: $this->ana);

    $resposta = listarAdmin($this, tokenDeUsuario($this, 'comum@example.test'))->assertForbidden();

    expect($resposta->json('code'))->toBe('forbidden')
        ->and($resposta->getContent())->not->toContain('ana@example.test');
});

it('exige autenticação, com 401 padronizado, também para token inválido (CA-09.4)', function () {
    listarAdmin($this, null)->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');
    listarAdmin($this, '999|invalido')->assertUnauthorized();
});

it('o acesso administrativo não permite cancelar reserva alheia (CA-09.4, RN-08)', function () {
    $reserva = reservaExistente($this->aurora, '10:00', '11:00', '2027-01-25', usuario: $this->ana);

    enviarComToken($this, 'PATCH', "/api/reservations/{$reserva->id}/cancel", $this->token)->assertForbidden();

    expect($reserva->fresh()->status->value)->toBe('confirmed');
});

it('a listagem pessoal continua trazendo só as reservas do próprio administrador (CA-09.1, CA-07.1)', function () {
    $admin = User::query()->where('email', 'admin@example.test')->firstOrFail();
    $propria = reservaExistente($this->aurora, '10:00', '11:00', '2027-01-25', usuario: $admin);
    reservaExistente($this->aurora, '12:00', '13:00', '2027-01-25', usuario: $this->ana);

    $pessoal = chamarComToken($this, 'GET', '/api/reservations', $this->token)->assertOk();

    expect(collect($pessoal->json('data'))->pluck('id')->all())->toBe([$propria->id])
        ->and($pessoal->json('data.0'))->not->toHaveKey('user');
});

it('só responde ao método GET (CA-09.1)', function () {
    foreach (['POST', 'PUT', 'PATCH', 'DELETE'] as $metodo) {
        enviarComToken($this, $metodo, '/api/admin/reservations', $this->token)->assertStatus(405);
    }
});

it('a consulta não altera reservas (CA-09.1)', function () {
    reservaExistente($this->aurora, '10:00', '11:00', '2027-01-25', usuario: $this->ana);
    $antes = DB::table('reservations')->get()->map(fn ($l) => (array) $l)->all();

    listarAdmin($this, $this->token)->assertOk();

    expect(DB::table('reservations')->get()->map(fn ($l) => (array) $l)->all())->toBe($antes);
});
