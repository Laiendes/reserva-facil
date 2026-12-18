<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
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
