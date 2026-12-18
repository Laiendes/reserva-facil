<?php

use Illuminate\Support\Arr;

/*
| Exposição da Swagger UI (Constituição V): habilitada por padrão só em local/testing, sobrescrevível por
| L5_SWAGGER_UI_ENABLED; desligada, nenhuma rota do pacote é registrada. O arquivo de configuração é avaliado sob
| ambientes simulados, sem recarregar a aplicação.
*/

/** Avalia config/l5-swagger.php com as variáveis dadas e devolve as rotas da documentação padrão. */
function rotasDaDocumentacaoCom(array $ambiente): array
{
    $anterior = [];

    foreach ($ambiente as $nome => $valor) {
        $anterior[$nome] = [$_ENV[$nome] ?? null, $_SERVER[$nome] ?? null];
        $valor === null ? [$_ENV[$nome], $_SERVER[$nome]] = [null, null] : [$_ENV[$nome], $_SERVER[$nome]] = [$valor, $valor];

        if ($valor === null) {
            unset($_ENV[$nome], $_SERVER[$nome]);
        }
    }

    try {
        $configuracao = require config_path('l5-swagger.php');
    } finally {
        foreach ($anterior as $nome => [$env, $server]) {
            $env === null ? Arr::forget($_ENV, $nome) : $_ENV[$nome] = $env;
            $server === null ? Arr::forget($_SERVER, $nome) : $_SERVER[$nome] = $server;
        }
    }

    return $configuracao['documentations']['default']['routes'];
}

it('a UI da documentação é registrada em local e testing por padrão (Constituição V)', function (string $ambiente) {
    $rotas = rotasDaDocumentacaoCom(['APP_ENV' => $ambiente, 'L5_SWAGGER_UI_ENABLED' => null]);

    expect($rotas['api'])->toBe('api/documentation')
        ->and($rotas['docs'])->toBe('docs');
})->with(['local', 'testing'])->group('Constituicao-V');

it('a UI da documentação fica desligada em produção e em staging por padrão, sem rotas registradas (Constituição V)', function (string $ambiente) {
    $rotas = rotasDaDocumentacaoCom(['APP_ENV' => $ambiente, 'L5_SWAGGER_UI_ENABLED' => null]);

    expect($rotas['api'])->toBeNull()
        ->and($rotas['docs'])->toBeNull()
        ->and($rotas['oauth2_callback'])->toBeNull();
})->with(['production', 'staging'])->group('Constituicao-V');

it('a variável L5_SWAGGER_UI_ENABLED sobrescreve o padrão do ambiente (Constituição V)', function () {
    expect(rotasDaDocumentacaoCom(['APP_ENV' => 'production', 'L5_SWAGGER_UI_ENABLED' => 'true'])['api'])->toBe('api/documentation')
        ->and(rotasDaDocumentacaoCom(['APP_ENV' => 'local', 'L5_SWAGGER_UI_ENABLED' => 'false'])['api'])->toBeNull()
        ->and(rotasDaDocumentacaoCom(['APP_ENV' => 'local', 'L5_SWAGGER_UI_ENABLED' => ''])['api'])->toBe('api/documentation');
})->group('Constituicao-V');

it('a UI e a documentação em JSON respondem 200 neste ambiente de testes (Constituição V)', function () {
    $this->get('/api/documentation')->assertOk();
    $this->get('/docs')->assertOk()->assertJsonPath('info.title', 'ReservaFácil API');
})->group('Constituicao-V');
