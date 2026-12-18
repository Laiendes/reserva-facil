<?php

use App\Models\Space;
use App\Models\User;
use App\Support\BusinessClock;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RotaDoFramework;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/*
| Verificação transversal do CA-02.5 e da RN-01: toda operação de negócio, exceto cadastro e login,
| exige autenticação. Cada linha usa o método HTTP correto e uma entrada válida, para que o 401 venha da
| autenticação e não de um 404, 405 ou 422. As rotas auxiliares do framework/Swagger ficam fora da contagem.
*/

/** As 12 operações protegidas: [método, URL com valores válidos, padrão da rota, corpo válido]. */
function operacoesProtegidas(): array
{
    $espaco = ['name' => 'Sala Aurora', 'description' => 'Com projetor', 'capacity' => 8, 'opening_time' => '08:00', 'closing_time' => '18:00'];
    $reserva = ['space_id' => 1, 'starts_at' => '2099-01-20T10:00:00-03:00', 'ends_at' => '2099-01-20T11:00:00-03:00'];

    return [
        'POST /api/logout' => ['POST', '/api/logout', 'api/logout', []],
        'GET /api/me' => ['GET', '/api/me', 'api/me', []],
        'GET /api/spaces' => ['GET', '/api/spaces', 'api/spaces', []],
        'GET /api/spaces/{space}' => ['GET', '/api/spaces/1', 'api/spaces/{space}', []],
        'POST /api/spaces' => ['POST', '/api/spaces', 'api/spaces', $espaco],
        'PATCH /api/spaces/{space}' => ['PATCH', '/api/spaces/1', 'api/spaces/{space}', ['capacity' => 5]],
        'GET /api/spaces/{space}/availability' => ['GET', '/api/spaces/1/availability?date=2099-01-20', 'api/spaces/{space}/availability', []],
        'POST /api/reservations' => ['POST', '/api/reservations', 'api/reservations', $reserva],
        'GET /api/reservations' => ['GET', '/api/reservations?page=1&per_page=15', 'api/reservations', []],
        'GET /api/reservations/{reservation}' => ['GET', '/api/reservations/1', 'api/reservations/{reservation}', []],
        'PATCH /api/reservations/{reservation}/cancel' => ['PATCH', '/api/reservations/1/cancel', 'api/reservations/{reservation}/cancel', []],
        'GET /api/admin/reservations' => ['GET', '/api/admin/reservations?page=1&per_page=15', 'api/admin/reservations', []],
    ];
}

/** Rotas de negócio registradas: tudo sob api/, exceto as auxiliares do Swagger. */
function rotasDeNegocio(): array
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RotaDoFramework $rota) => str_starts_with($rota->uri(), 'api/') && ! str_starts_with($rota->uri(), 'api/documentation') && $rota->uri() !== 'api/oauth2-callback')
        ->flatMap(fn (RotaDoFramework $rota) => collect($rota->methods())->reject(fn ($m) => $m === 'HEAD')->map(fn ($m) => ['metodo' => $m, 'uri' => $rota->uri(), 'rota' => $rota]))
        ->values()
        ->all();
}

it('responde 401 padronizado a toda operação protegida sem credencial, com método e entrada válidos (CA-02.5, RN-01)', function (string $metodo, string $url, string $padrao, array $corpo) {
    $resposta = enviarComToken($this, $metodo, $url, null, $corpo)->assertUnauthorized();

    expect($resposta->json())->toBe(['message' => 'Não autenticado.', 'code' => 'unauthenticated']);
})->with(operacoesProtegidas());

it('responde 401 padronizado a toda operação protegida com credencial inválida (CA-02.5, RN-01)', function (string $metodo, string $url, string $padrao, array $corpo, string $credencial) {
    $resposta = enviarComToken($this, $metodo, $url, $credencial, $corpo)->assertUnauthorized();

    expect($resposta->json())->toBe(['message' => 'Não autenticado.', 'code' => 'unauthenticated']);
})->with(function () {
    foreach (operacoesProtegidas() as $rotulo => [$metodo, $url, $padrao, $corpo]) {
        yield "$rotulo com token desconhecido" => [$metodo, $url, $padrao, $corpo, '999|'.str_repeat('a', 40)];
        yield "$rotulo com token malformado" => [$metodo, $url, $padrao, $corpo, 'lixo'];
    }
});

it('responde 401, e não 403, a quem chega com token inválido às rotas de administração (CA-02.5, RN-01)', function () {
    enviarComToken($this, 'GET', '/api/admin/reservations', '999|'.str_repeat('b', 40))->assertUnauthorized();
    enviarComToken($this, 'POST', '/api/spaces', null, ['name' => 'X', 'capacity' => 1, 'opening_time' => '08:00', 'closing_time' => '18:00'])->assertUnauthorized();
});

it('responde 401 a token revogado em toda operação protegida (CA-02.4, CA-02.5, RN-01)', function () {
    $token = tokenDeUsuario($this);
    enviarComToken($this, 'POST', '/api/logout', $token)->assertNoContent();

    foreach (operacoesProtegidas() as [$metodo, $url, , $corpo]) {
        enviarComToken($this, $metodo, $url, $token, $corpo)->assertUnauthorized();
    }
});

it('a entrada de cada linha chega à rota e ao controlador esperados, protegida por auth:sanctum, sem cair em 404 ou 405 (CA-02.5)', function (string $metodo, string $url, string $padrao) {
    $rota = Route::getRoutes()->match(Request::create($url, $metodo));

    expect($rota->uri())->toBe($padrao)
        ->and($rota->methods())->toContain($metodo)
        ->and($rota->gatherMiddleware())->toContain('auth:sanctum');
})->with(fn () => array_map(fn (array $linha) => array_slice($linha, 0, 3), operacoesProtegidas()));

/** Código HTTP de sucesso previsto no contrato (openapi.yaml) para cada operação protegida. */
function statusDeSucessoDoContrato(string $metodo, string $padrao): int
{
    return match (true) {
        $padrao === 'api/logout' => 204,
        $metodo === 'POST' && in_array($padrao, ['api/spaces', 'api/reservations'], true) => 201,
        default => 200,
    };
}

it('com credencial válida e dados reais, cada operação protegida responde exatamente o código de sucesso do contrato (CA-02.5)', function (string $metodo, string $url, string $padrao, array $corpo) {
    $admin = User::factory()->admin()->create(['email' => 'admin@example.test']);
    $token = emitirToken($this, 'admin@example.test');

    // Dia local 10 dias à frente do relógio REAL do PostgreSQL: margem ampla para a reserva a cancelar continuar futura.
    $agoraNoBanco = Carbon::parse(DB::selectOne('select clock_timestamp() as agora')->agora);
    $dia = (new BusinessClock)->localDate($agoraNoBanco->copy()->addDays(10));

    $espaco = Space::factory()->create(['opening_time' => '00:00', 'closing_time' => '23:59']);
    $reserva = reservaExistente($espaco, '10:00', '11:00', $dia, usuario: $admin);

    $url = str_replace(['/spaces/1', '/reservations/1', '2099-01-20'], ["/spaces/{$espaco->id}", "/reservations/{$reserva->id}", $dia], $url);

    if ($padrao === 'api/reservations' && $metodo === 'POST') {
        $corpo = corpoDeReserva($espaco, '14:00', '15:00', $dia);
    }

    $resposta = enviarComToken($this, $metodo, $url, $token, $corpo);

    expect($resposta->status())->toBe(statusDeSucessoDoContrato($metodo, $padrao), $resposta->getContent());

    if ($padrao === 'api/reservations/{reservation}/cancel') {
        expect($reserva->refresh()->status->value)->toBe('cancelled');
    }
})->with(operacoesProtegidas());

it('a lista de operações protegidas é exatamente o conjunto das rotas de negócio, menos cadastro e login (CA-02.5, RN-01)', function () {
    $registradas = collect(rotasDeNegocio())
        ->map(fn (array $r) => $r['metodo'].' '.$r['uri'])
        ->reject(fn (string $assinatura) => in_array($assinatura, ['POST api/register', 'POST api/login'], true))
        ->sort()->values()->all();

    $verificadas = collect(operacoesProtegidas())->map(fn (array $linha) => $linha[0].' '.$linha[2])->sort()->values()->all();

    expect($verificadas)->toHaveCount(12)
        ->and($verificadas)->toBe($registradas);
});

it('as únicas operações de negócio públicas são cadastro e login; todas as outras exigem auth:sanctum (CA-02.5, RN-01)', function () {
    $publicas = collect(rotasDeNegocio())
        ->reject(fn (array $r) => in_array('auth:sanctum', $r['rota']->gatherMiddleware(), true))
        ->map(fn (array $r) => $r['metodo'].' '.$r['uri'])
        ->sort()->values()->all();

    expect($publicas)->toBe(['POST api/login', 'POST api/register'])
        ->and(rotasDeNegocio())->toHaveCount(14);
});
