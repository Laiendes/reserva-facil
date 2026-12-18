<?php

use App\Enums\UserRoleEnum;
use App\Exceptions\Domain\DomainException;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;

/*
| Rotas exclusivas de teste, registradas aqui (nunca em routes/api.php). Este arquivo não usa
| banco de dados: o grupo Feature/Infra não aplica RefreshDatabase.
*/

beforeEach(function () {
    $conflito = new class('Conflito de teste.', 409, 'conflito_de_teste') extends DomainException {};

    Route::prefix('api')->middleware('api')->group(function () use ($conflito) {
        Route::get('/teste/autenticado', fn () => response()->json(['ok' => true]))->middleware('auth:sanctum');
        Route::get('/teste/proibido', fn () => abort(403));
        Route::post('/teste/validacao', fn (Request $request) => $request->validate(['nome' => 'required']));
        Route::get('/teste/limitado', fn () => response()->json(['ok' => true]))->middleware('throttle:1,1');
        Route::get('/teste/admin', fn () => response()->json(['ok' => true]))->middleware(['auth:sanctum', 'admin']);
        Route::get('/teste/dominio', fn () => throw $conflito);
        Route::get('/teste/inesperado', fn () => throw new RuntimeException('SELECT * FROM segredos'));
    });
});

dataset('modosDeDepuracao', [
    'APP_DEBUG desligado' => false,
    'APP_DEBUG ligado' => true,
]);

function semVazamento($resposta): void
{
    $corpo = $resposta->json();

    foreach (['trace', 'exception', 'file', 'line'] as $chave) {
        expect($corpo)->not->toHaveKey($chave);
    }

    expect($resposta->getContent())->not->toContain('vendor/')
        ->and($resposta->getContent())->not->toContain('SELECT');
}

it('responde 401 com message e code quando não há credencial', function (bool $debug) {
    config(['app.debug' => $debug]);

    $resposta = $this->getJson('/api/teste/autenticado')->assertStatus(401);

    expect($resposta->json())->toBe(['message' => 'Não autenticado.', 'code' => 'unauthenticated']);
    semVazamento($resposta);
})->with('modosDeDepuracao');

it('responde 403 com message e code para acesso proibido', function (bool $debug) {
    config(['app.debug' => $debug]);

    $resposta = $this->getJson('/api/teste/proibido')->assertStatus(403);

    expect($resposta->json())->toBe(['message' => 'Acesso não permitido.', 'code' => 'forbidden']);
    semVazamento($resposta);
})->with('modosDeDepuracao');

it('responde 404 com message e code para rota inexistente', function (bool $debug) {
    config(['app.debug' => $debug]);

    $resposta = $this->getJson('/api/rota-que-nao-existe')->assertStatus(404);

    expect($resposta->json())->toBe(['message' => 'Recurso não encontrado.', 'code' => 'not_found']);
    semVazamento($resposta);
})->with('modosDeDepuracao');

it('responde 422 com message, code e errors por campo', function (bool $debug) {
    config(['app.debug' => $debug]);

    $resposta = $this->postJson('/api/teste/validacao', [])->assertStatus(422);

    expect($resposta->json())->toHaveKeys(['message', 'code', 'errors'])
        ->and($resposta->json('code'))->toBe('validation_failed')
        ->and($resposta->json('errors'))->toHaveKey('nome')
        ->and($resposta->json('errors.nome'))->toBeArray();
    semVazamento($resposta);
})->with('modosDeDepuracao');

it('responde 429 com message e code ao exceder o limite de tentativas', function (bool $debug) {
    config(['app.debug' => $debug]);

    $this->getJson('/api/teste/limitado')->assertOk();
    $resposta = $this->getJson('/api/teste/limitado')->assertStatus(429);

    expect($resposta->json())->toBe(['message' => 'Muitas tentativas. Tente novamente mais tarde.', 'code' => 'too_many_attempts']);
    semVazamento($resposta);
})->with('modosDeDepuracao');

it('converte uma exceção de domínio em status e code próprios, sem errors', function (bool $debug) {
    config(['app.debug' => $debug]);

    $resposta = $this->getJson('/api/teste/dominio')->assertStatus(409);

    expect($resposta->json())->toBe(['message' => 'Conflito de teste.', 'code' => 'conflito_de_teste']);
    semVazamento($resposta);
})->with('modosDeDepuracao');

it('responde 500 genérico para erro inesperado, sem expor detalhes internos', function (bool $debug) {
    config(['app.debug' => $debug]);

    $resposta = $this->getJson('/api/teste/inesperado')->assertStatus(500);

    expect($resposta->json())->toBe(['message' => 'Erro interno do servidor.', 'code' => 'server_error']);
    semVazamento($resposta);
})->with('modosDeDepuracao');

it('não inclui errors fora das respostas 422', function () {
    $resposta = $this->getJson('/api/teste/proibido');

    expect($resposta->json())->not->toHaveKey('errors');
});

it('responde 401 em JSON mesmo sem o cabeçalho Accept e sem rota de login', function () {
    $resposta = $this->get('/api/teste/autenticado');

    $resposta->assertStatus(401);
    expect($resposta->headers->get('Location'))->toBeNull()
        ->and($resposta->json())->toBe(['message' => 'Não autenticado.', 'code' => 'unauthenticated']);
});

it('responde 405 com method_not_allowed e o cabeçalho Allow', function () {
    $resposta = $this->postJson('/api/teste/autenticado')->assertStatus(405);

    expect($resposta->json())->toBe(['message' => 'Método não permitido.', 'code' => 'method_not_allowed'])
        ->and($resposta->headers->get('Allow'))->toContain('GET');
    semVazamento($resposta);
});

it('responde 429 com Retry-After e os cabeçalhos de limite fornecidos pelo middleware', function () {
    $this->getJson('/api/teste/limitado')->assertOk();
    $resposta = $this->getJson('/api/teste/limitado')->assertStatus(429);

    expect($resposta->headers->has('Retry-After'))->toBeTrue()
        ->and((int) $resposta->headers->get('Retry-After'))->toBeGreaterThan(0)
        ->and($resposta->headers->get('X-RateLimit-Limit'))->toBe('1')
        ->and($resposta->headers->get('X-RateLimit-Remaining'))->toBe('0')
        ->and($resposta->headers->has('X-RateLimit-Reset'))->toBeTrue();
});

it('combina auth:sanctum e admin: 401 sem autenticação', function () {
    $resposta = $this->getJson('/api/teste/admin')->assertStatus(401);

    expect($resposta->json())->toBe(['message' => 'Não autenticado.', 'code' => 'unauthenticated']);
});

it('combina auth:sanctum e admin: 403 para usuário comum autenticado', function () {
    Sanctum::actingAs(User::factory()->make(['role' => UserRoleEnum::User]));

    $resposta = $this->getJson('/api/teste/admin')->assertStatus(403);

    expect($resposta->json())->toBe(['message' => 'Acesso não permitido.', 'code' => 'forbidden']);
});

it('combina auth:sanctum e admin: 200 para administrador autenticado', function () {
    Sanctum::actingAs(User::factory()->admin()->make());

    $this->getJson('/api/teste/admin')->assertOk()->assertExactJson(['ok' => true]);
});
