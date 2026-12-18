<?php

use App\Models\Reservation;
use App\Models\Space;
use App\Models\User;
use App\Support\BusinessClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\Concurrency\Support\ConcurrentRunner;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Suítes de teste
|--------------------------------------------------------------------------
|
| Toda suíte que usa o framework estende Tests\TestCase, cuja guarda impede qualquer operação
| destrutiva fora do banco reserva_facil_test. RefreshDatabase vale para Unit e para os
| diretórios de Feature, exceto Feature/Infra (testes da própria guarda, que não migram o banco).
| Os testes de concorrência (grupo "concurrency") não usam transação e serão registrados à parte.
|
*/

pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Unit');

foreach (glob(__DIR__.'/Feature/*', GLOB_ONLYDIR) as $diretorio) {
    $suite = pest()->extend(TestCase::class);

    if (basename($diretorio) !== 'Infra') {
        $suite->use(RefreshDatabase::class);
    }

    $suite->in($diretorio);
}

// Concorrência real (grupo "concurrency"): SEM RefreshDatabase nem transação envolvente, pois os processos filhos
// precisam enxergar dados commitados. A guarda do banco roda no TestCase e de novo antes de cada truncation.
pest()->extend(TestCase::class)
    ->group('concurrency')
    ->beforeEach(fn () => ConcurrentRunner::preparar())
    ->afterEach(fn () => ConcurrentRunner::limpar())
    ->in('Concurrency');

/*
|--------------------------------------------------------------------------
| Auxiliares de autenticação com tokens Sanctum reais
|--------------------------------------------------------------------------
|
| O guard auth:sanctum guarda em memória o usuário já resolvido; dentro de um mesmo teste a
| aplicação é reaproveitada entre requisições. forgetGuards() reproduz o comportamento de
| produção (cada requisição resolve o token de novo), tornando a revogação observável.
|
*/

/** Faz login real pelo endpoint e devolve o token Bearer emitido. */
function emitirToken(TestCase $teste, string $email, string $senha = 'password'): string
{
    $teste->flushHeaders();

    return $teste->postJson('/api/login', ['email' => $email, 'password' => $senha])
        ->assertOk()
        ->json('data.token');
}

/** Executa uma requisição JSON autenticada por um token real (ou sem token, se for null). */
function chamarComToken(TestCase $teste, string $metodo, string $uri, ?string $token): TestResponse
{
    app('auth')->forgetGuards();
    $teste->flushHeaders();

    if ($token !== null) {
        $teste->withHeader('Authorization', 'Bearer '.$token);
    }

    return $teste->json($metodo, $uri);
}

/** Cria um administrador e devolve um token real emitido pelo login. */
function tokenDeAdmin(TestCase $teste, string $email = 'admin@example.test'): string
{
    User::factory()->admin()->create(['email' => $email]);

    return emitirToken($teste, $email);
}

/** Cria um usuário comum e devolve um token real emitido pelo login. */
function tokenDeUsuario(TestCase $teste, string $email = 'ana@example.test'): string
{
    User::factory()->create(['email' => $email]);

    return emitirToken($teste, $email);
}

/** Requisição JSON com corpo, autenticada por token real (ou sem token, se for null). */
function enviarComToken(TestCase $teste, string $metodo, string $uri, ?string $token, array $corpo = []): TestResponse
{
    app('auth')->forgetGuards();
    $teste->flushHeaders();

    if ($token !== null) {
        $teste->withHeader('Authorization', 'Bearer '.$token);
    }

    return $teste->json($metodo, $uri, $corpo);
}

/** Corpo de criação de reserva no dia local informado, com offset explícito -03:00. */
function corpoDeReserva(Space $espaco, string $inicio, string $fim, string $dia = '2027-01-20'): array
{
    return [
        'space_id' => $espaco->id,
        'starts_at' => "{$dia}T{$inicio}:00-03:00",
        'ends_at' => "{$dia}T{$fim}:00-03:00",
    ];
}

/** Cria, por factory, uma reserva do espaço no dia local e horário local informados. */
function reservaExistente(Space $espaco, string $inicio, string $fim, string $dia = '2027-01-20', bool $cancelada = false, ?User $usuario = null): Reservation
{
    $relogio = new BusinessClock;
    $fabrica = Reservation::factory()->for($espaco)->state([
        'starts_at' => $relogio->atLocal($dia, $inicio),
        'ends_at' => $relogio->atLocal($dia, $fim),
    ]);

    if ($usuario !== null) {
        $fabrica = $fabrica->for($usuario);
    }

    return ($cancelada ? $fabrica->cancelled() : $fabrica)->create();
}
