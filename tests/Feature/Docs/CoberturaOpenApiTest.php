<?php

use Illuminate\Routing\Route as RotaDoFramework;
use Illuminate\Support\Facades\Route;

/*
| Contrato da documentação (Constituição V, Plano R11): cada uma das 14 operações de negócio registradas nas rotas possui
| operação em storage/api-docs/api-docs.json, com respostas e exemplos, e a documentação não declara operações que
| não existem. O arquivo é gerado por `sail artisan l5-swagger:generate` (não versionado): se faltar, o teste FALHA.
*/

/** Documentação gerada, ou falha orientando a geração prévia (nunca ignora o teste). */
function documentacaoGerada(): array
{
    $caminho = storage_path('api-docs/api-docs.json');

    if (! is_file($caminho)) {
        test()->fail("Documentação OpenAPI ausente em {$caminho}. Gere-a antes de testar: sail artisan l5-swagger:generate");
    }

    $documentacao = json_decode(file_get_contents($caminho), true);

    if (! is_array($documentacao) || ! isset($documentacao['paths'])) {
        test()->fail('storage/api-docs/api-docs.json não é um JSON OpenAPI válido. Gere-a novamente: sail artisan l5-swagger:generate');
    }

    return $documentacao;
}

/**
 * Operações de negócio registradas: tudo sob api/, exceto as auxiliares do Swagger; "up" e as rotas do Sanctum
 * não estão sob api/ e, portanto, não entram.
 *
 * @return array<string, RotaDoFramework> "MÉTODO /caminho/{param}" (sem o prefixo api) => rota
 */
function operacoesDeNegocioRegistradas(): array
{
    $operacoes = [];

    foreach (Route::getRoutes()->getRoutes() as $rota) {
        $uri = $rota->uri();

        if (! str_starts_with($uri, 'api/') || str_starts_with($uri, 'api/documentation') || $uri === 'api/oauth2-callback') {
            continue;
        }

        foreach ($rota->methods() as $metodo) {
            if ($metodo !== 'HEAD') {
                $operacoes[$metodo.' /'.substr($uri, 4)] = $rota;
            }
        }
    }

    return $operacoes;
}

/** Operações da documentação no mesmo formato. */
function operacoesDocumentadas(array $documentacao): array
{
    $operacoes = [];

    foreach ($documentacao['paths'] as $caminho => $item) {
        foreach ($item as $metodo => $operacao) {
            if (in_array($metodo, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                $operacoes[strtoupper($metodo).' '.$caminho] = $operacao;
            }
        }
    }

    return $operacoes;
}

/** Indica se algum objeto de mídia do trecho traz `example` ou `examples`. */
function temExemploDeMidia(array $trecho): bool
{
    foreach ($trecho['content'] ?? [] as $midia) {
        if (isset($midia['example']) || isset($midia['examples'])) {
            return true;
        }
    }

    return false;
}

it('a documentação gerada existe e é um JSON OpenAPI válido (Constituição V)', function () {
    $documentacao = documentacaoGerada();

    expect($documentacao['openapi'])->toBeString()
        ->and($documentacao['info']['title'])->toBe('ReservaFácil API')
        ->and($documentacao['servers'][0]['url'])->toBe('http://localhost/api')
        ->and($documentacao['components']['securitySchemes']['bearerAuth'])->toBe(['type' => 'http', 'scheme' => 'bearer']);
})->group('Constituicao-V');

it('as 14 operações de negócio registradas nas rotas são exatamente as 14 documentadas, sem sobras nem faltas (Constituição V)', function () {
    $registradas = array_keys(operacoesDeNegocioRegistradas());
    $documentadas = array_keys(operacoesDocumentadas(documentacaoGerada()));

    sort($registradas);
    sort($documentadas);

    expect($registradas)->toHaveCount(14)
        ->and($documentadas)->toHaveCount(14)
        ->and($documentadas)->toBe($registradas);
})->group('Constituicao-V');

it('cada operação de negócio documentada tem resumo, tag, respostas e exemplos (Constituição V)', function () {
    $documentacao = documentacaoGerada();

    foreach (operacoesDocumentadas($documentacao) as $assinatura => $operacao) {
        expect($operacao['summary'] ?? '')->not->toBe('', "{$assinatura} sem resumo")
            ->and($operacao['tags'] ?? [])->not->toBeEmpty("{$assinatura} sem tag")
            ->and($operacao['responses'] ?? [])->not->toBeEmpty("{$assinatura} sem respostas");

        $sucessos = array_filter($operacao['responses'], fn ($codigo) => str_starts_with((string) $codigo, '2'), ARRAY_FILTER_USE_KEY);
        expect($sucessos)->not->toBeEmpty("{$assinatura} sem resposta de sucesso");

        // Toda resposta de sucesso com corpo traz exemplo; todo corpo de requisição traz exemplo ao menos nas propriedades do schema.
        foreach ($sucessos as $codigo => $resposta) {
            if (isset($resposta['content'])) {
                expect(temExemploDeMidia($resposta))->toBeTrue("{$assinatura} {$codigo} sem exemplo");
            }
        }

        if (isset($operacao['requestBody'])) {
            $nomeDoSchema = basename($operacao['requestBody']['content']['application/json']['schema']['$ref'] ?? '');

            expect($operacao['requestBody']['required'] ?? false)->toBeTrue("{$assinatura} corpo não obrigatório");
            expect(str_contains(json_encode($documentacao['components']['schemas'][$nomeDoSchema] ?? []), '"example"'))->toBeTrue("{$assinatura} sem exemplo de requisição");
        }
    }
})->group('Constituicao-V');

it('apenas cadastro e login são públicos na documentação; as outras doze exigem Bearer (CA-02.5, Constituição V)', function () {
    $documentacao = documentacaoGerada();
    $publicas = [];
    $protegidas = [];

    foreach (operacoesDocumentadas($documentacao) as $assinatura => $operacao) {
        $seguranca = $operacao['security'] ?? $documentacao['security'] ?? [];

        if ($seguranca === []) {
            $publicas[] = $assinatura;
        } else {
            $protegidas[] = $assinatura;
            expect($seguranca)->toBe([['bearerAuth' => []]])
                ->and(array_key_exists('401', $operacao['responses']))->toBeTrue("{$assinatura} protegida sem resposta 401");
        }
    }

    sort($publicas);

    expect($publicas)->toBe(['POST /login', 'POST /register'])
        ->and($protegidas)->toHaveCount(12);
})->group('CA-02.5', 'Constituicao-V');

it('os parâmetros de caminho de cada operação documentada correspondem aos parâmetros da rota registrada (Constituição V)', function () {
    $documentacao = documentacaoGerada();
    $documentadas = operacoesDocumentadas($documentacao);

    foreach (operacoesDeNegocioRegistradas() as $assinatura => $rota) {
        $nomesDaRota = $rota->parameterNames();
        sort($nomesDaRota);

        $parametros = $documentacao['paths'][explode(' ', $assinatura)[1]]['parameters'] ?? [];
        $parametros = array_merge($parametros, $documentadas[$assinatura]['parameters'] ?? []);
        $nomesDocumentados = [];

        foreach ($parametros as $parametro) {
            $parametro = isset($parametro['$ref']) ? $documentacao['components']['parameters'][basename($parametro['$ref'])] : $parametro;

            if ($parametro['in'] === 'path') {
                $nomesDocumentados[] = $parametro['name'];
            }
        }

        sort($nomesDocumentados);
        expect($nomesDocumentados)->toBe($nomesDaRota, "parâmetros de caminho divergentes em {$assinatura}");
    }
})->group('Constituicao-V');

it('a documentação não expõe senhas, tokens reais nem credenciais, apenas exemplos fictícios (Constituição V)', function () {
    $conteudo = file_get_contents(storage_path('api-docs/api-docs.json'));

    expect(preg_match('/\d+\|[A-Za-z0-9]{30,}/', $conteudo))->toBe(0)
        ->and(str_contains($conteudo, (string) config('database.connections.pgsql.password')) && config('database.connections.pgsql.password') !== '')->toBeFalse()
        ->and($conteudo)->toContain('@example.test');
})->group('Constituicao-V');
