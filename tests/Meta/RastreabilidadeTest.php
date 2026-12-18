<?php

/*
| Rastreabilidade (SC-002, Plano R9): cada um dos 42 critérios de aceite (CA) e das 14 regras de negócio (RN)
| da especificação aprovada aparece em teste, e nenhum teste cita um identificador que a especificação não define.
|
| ATENÇÃO: a presença de um ID é um indício de cobertura, não a prova do comportamento. A prova está no corpo dos
| testes, resumida em evidence/test-coverage-check.md. Os critérios que dependem de fases posteriores ficam
| declarados abaixo, e o teste exige que continuem ausentes até a fase correspondente: assim, nenhum deles pode
| ser contado como coberto antes da hora, e a lista precisa ser atualizada quando a Fase 14 for executada.
*/

/** Critérios cuja comprovação definitiva depende dos testes de concorrência real da Fase 14 (T134 em diante). */
const CRITERIOS_AGUARDANDO_FASE_14 = ['CA-06.6'];

function raizDoProjeto(): string
{
    return dirname(__DIR__, 2);
}

/** @return array{ca: list<string>, rn: list<string>} identificadores definidos em um documento */
function identificadoresDefinidos(string $caminho): array
{
    $texto = file_get_contents(raizDoProjeto().'/'.$caminho);
    preg_match_all('/\bCA-\d{2}\.\d\b/', $texto, $ca);
    preg_match_all('/\bRN-\d{2}\b/', $texto, $rn);

    return ['ca' => array_values(array_unique($ca[0])), 'rn' => array_values(array_unique($rn[0]))];
}

/** @return list<string> */
function arquivosDeTeste(): array
{
    $arquivos = [];
    $iterador = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(raizDoProjeto().'/tests', FilesystemIterator::SKIP_DOTS));

    foreach ($iterador as $arquivo) {
        $caminho = $arquivo->getPathname();

        // Este arquivo e os auxiliares não são testes de comportamento: citá-los criaria cobertura artificial.
        if (str_ends_with($caminho, 'Test.php') && ! str_contains($caminho, '/tests/Meta/') && ! str_contains($caminho, '/tests/Support/')) {
            $arquivos[] = $caminho;
        }
    }

    sort($arquivos);

    return $arquivos;
}

/** Remove comentários e docblocks (preservando a numeração de linhas), para que código comentado não conte como cobertura. */
function semComentarios(string $codigo): string
{
    $resultado = '';

    foreach (token_get_all($codigo) as $token) {
        if (is_array($token) && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            $resultado .= str_repeat("\n", substr_count($token[1], "\n"));

            continue;
        }

        $resultado .= is_array($token) ? $token[1] : $token;
    }

    return $resultado;
}

/**
 * Extrai os IDs de um código de teste. Esta é a MESMA implementação usada na varredura real e nas fixtures.
 * `titulos`: apenas títulos de `it`/`test` e `->group(...)` em código executável (comentários desconsiderados);
 * `texto`: qualquer ocorrência no arquivo, inclusive comentários (usado para detectar IDs inexistentes e citações antecipadas).
 *
 * @return array{titulos: list<string>, texto: list<string>}
 */
function idsDoCodigoDeTeste(string $codigo): array
{
    $executavel = semComentarios($codigo);

    $trechosDeTitulo = [];
    preg_match_all('/\b(?:it|test)\(\s*\'((?:[^\'\\\\]|\\\\.)*)\'/s', $executavel, $encontrados);
    array_push($trechosDeTitulo, ...$encontrados[1]);
    preg_match_all('/->group\(\s*\'([^\']+)\'/', $executavel, $encontrados);
    array_push($trechosDeTitulo, ...$encontrados[1]);

    preg_match_all('/\b(?:CA-\d{2}\.\d|RN-\d{2})\b/', implode("\n", $trechosDeTitulo), $nosTitulos);
    preg_match_all('/\b(?:CA-\d{2}\.\d|RN-\d{2})\b/', $codigo, $emQualquerLugar);

    return ['titulos' => $nosTitulos[0], 'texto' => $emQualquerLugar[0]];
}

/**
 * IDs citados em todos os testes: onde aparecem nos títulos/grupos e onde aparecem em qualquer lugar.
 *
 * @return array{titulos: array<string, list<string>>, texto: array<string, list<string>>}
 */
function idsCitadosNosTestes(): array
{
    $titulos = [];
    $texto = [];

    foreach (arquivosDeTeste() as $arquivo) {
        $relativo = str_replace(raizDoProjeto().'/', '', $arquivo);
        $ids = idsDoCodigoDeTeste(file_get_contents($arquivo));

        foreach ($ids['titulos'] as $id) {
            $titulos[$id][] = $relativo;
        }

        foreach ($ids['texto'] as $id) {
            $texto[$id][] = $relativo;
        }
    }

    return ['titulos' => array_map('array_unique', $titulos), 'texto' => array_map('array_unique', $texto)];
}

it('a especificação aprovada define exatamente 42 critérios de aceite e 14 regras de negócio (SC-002)', function () {
    $definidos = identificadoresDefinidos('docs/sdd/SPECIFICATION.md');

    expect($definidos['ca'])->toHaveCount(42)
        ->and($definidos['rn'])->toHaveCount(14)
        ->and($definidos['ca'][0])->toBe('CA-01.1')
        ->and(end($definidos['ca']))->toBe('CA-09.4');
});

it('a especificação funcional (spec.md) define os mesmos identificadores que a especificação de origem (SC-002)', function () {
    $origem = identificadoresDefinidos('docs/sdd/SPECIFICATION.md');
    $funcional = identificadoresDefinidos('specs/001-reserva-facil-mvp/spec.md');

    expect($funcional['ca'])->toEqualCanonicalizing($origem['ca'])
        ->and($funcional['rn'])->toEqualCanonicalizing($origem['rn']);
});

it('cada um dos 42 critérios de aceite aparece em ao menos um teste, exceto os que aguardam a Fase 14 (SC-002)', function () {
    $definidos = identificadoresDefinidos('docs/sdd/SPECIFICATION.md')['ca'];
    $citados = array_keys(idsCitadosNosTestes()['texto']);

    $ausentes = array_values(array_diff($definidos, $citados));

    expect($ausentes)->toBe(CRITERIOS_AGUARDANDO_FASE_14);
});

it('cada critério coberto aparece no título de um teste ou em um grupo, e não apenas em comentário (SC-002)', function () {
    $definidos = identificadoresDefinidos('docs/sdd/SPECIFICATION.md')['ca'];
    $nosTitulos = array_keys(idsCitadosNosTestes()['titulos']);

    $soEmComentario = array_values(array_diff(array_diff($definidos, CRITERIOS_AGUARDANDO_FASE_14), $nosTitulos));

    expect($soEmComentario)->toBe([]);
});

it('cada uma das 14 regras de negócio aparece no título de um teste ou em um grupo (SC-002, T130)', function () {
    $definidos = identificadoresDefinidos('docs/sdd/SPECIFICATION.md')['rn'];
    $nosTitulos = array_keys(idsCitadosNosTestes()['titulos']);

    expect(array_values(array_diff($definidos, $nosTitulos)))->toBe([]);
});

it('os critérios que aguardam a Fase 14 continuam sem citação em testes: a lista deve ser atualizada quando eles existirem (SC-001)', function () {
    $citados = array_keys(idsCitadosNosTestes()['texto']);

    expect(array_values(array_intersect(CRITERIOS_AGUARDANDO_FASE_14, $citados)))->toBe([]);
});

it('nenhum teste cita um CA ou RN que a especificação não define, impedindo testes fora do escopo (SC-002)', function () {
    $definidos = identificadoresDefinidos('docs/sdd/SPECIFICATION.md');
    $citados = array_keys(idsCitadosNosTestes()['texto']);

    $inexistentes = array_values(array_diff($citados, $definidos['ca'], $definidos['rn']));

    expect($inexistentes)->toBe([]);
});

it('o extrator de títulos reconhece títulos e grupos, e não confunde um com o outro (R9)', function () {
    $ids = idsDoCodigoDeTeste("<?php\n// CA-01.1 só em comentário\nit('cobre CA-02.3 e RN-05', function () {})->group('RN-07');\n");

    expect($ids['titulos'])->toBe(['CA-02.3', 'RN-05', 'RN-07'])
        ->and($ids['texto'])->toContain('CA-01.1');
});

it('um it() comentado, em linha, em bloco ou em docblock, não conta como cobertura (R9)', function () {
    $codigo = <<<'PHP'
    <?php
    // it('cobre CA-03.1 em comentário de linha', function () {});
    /* it('cobre CA-03.2 em comentário de bloco', function () {}); */
    /**
     * test('cobre RN-03 em docblock', function () {});
     */
    it('cobre CA-03.3 de verdade', function () {});
    PHP;

    $ids = idsDoCodigoDeTeste($codigo);

    expect($ids['titulos'])->toBe(['CA-03.3'])
        ->and($ids['texto'])->toContain('CA-03.1', 'CA-03.2', 'RN-03');
});

it('um group() comentado não conta como cobertura (R9)', function () {
    $codigo = <<<'PHP'
    <?php
    it('cobre CA-04.1', function () {})
        // ->group('RN-08')
        ->group('RN-09');
    /* it('x', function () {})->group('RN-10'); */
    PHP;

    $ids = idsDoCodigoDeTeste($codigo);

    expect($ids['titulos'])->toBe(['CA-04.1', 'RN-09'])
        ->and($ids['titulos'])->not->toContain('RN-08', 'RN-10');
});
