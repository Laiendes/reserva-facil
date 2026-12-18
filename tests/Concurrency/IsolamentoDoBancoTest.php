<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Concurrency\Support\ConcurrentRunner as Runner;
use Tests\Support\SanitizadorDeDiagnostico;

/*
| Guarda de isolamento dos testes de concorrência (Constituição V, R10): o filho se recusa a executar fora de
| reserva_facil_test e o pai aborta antes de truncar ou de iniciar filhos. Nenhuma credencial é exibida.
*/

/** Executa o filho cru com o ambiente dado, sem enviar a largada; devolve [código de saída, stdout, stderr]. */
function executarFilhoCru(array $sobrescritas): array
{
    $processo = new Process([PHP_BINARY, Runner::caminhoDoFilho()], dirname(__DIR__, 2), $sobrescritas + Runner::ambienteDosFilhos(), null, 60);
    $entrada = new InputStream;
    $processo->setInput($entrada);
    $processo->start();
    $entrada->write(json_encode(['token' => null, 'method' => 'GET', 'url' => '/api/me', 'body' => []])."\n");
    $entrada->close();
    $processo->wait();

    return [$processo->getExitCode(), $processo->getOutput(), $processo->getErrorOutput()];
}

it('o filho se recusa a executar com DB_DATABASE diferente de reserva_facil_test, sem sinalizar READY (Constituição V)', function (string $banco) {
    [$codigo, $saida, $erro] = executarFilhoCru(['DB_DATABASE' => $banco]);

    expect($codigo)->not->toBe(0)
        ->and($saida)->not->toContain('READY')
        ->and($erro)->toContain('execução recusada')
        ->and($erro)->not->toContain((string) config('database.connections.pgsql.password'));
})->with(['reserva_facil', 'reserva_facil_test_2', 'postgres', ''])->group('Constituicao-V');

it('o filho se recusa a executar quando APP_ENV não é testing (Constituição V)', function () {
    [$codigo, $saida, $erro] = executarFilhoCru(['APP_ENV' => 'local']);

    expect($codigo)->not->toBe(0)
        ->and($saida)->not->toContain('READY')
        ->and($erro)->toContain('APP_ENV');
})->group('Constituicao-V');

it('o filho com o ambiente correto confirma current_database() e chega ao READY (Constituição V)', function () {
    $processo = new Process([PHP_BINARY, Runner::caminhoDoFilho()], dirname(__DIR__, 2), Runner::ambienteDosFilhos(), null, 60);
    $entrada = new InputStream;
    $processo->setInput($entrada);
    $processo->start();
    $entrada->write(json_encode(['token' => null, 'method' => 'GET', 'url' => '/api/me', 'body' => []])."\n");

    $saida = '';
    $limite = microtime(true) + 30;
    while (! str_contains($saida, "READY\n") && microtime(true) < $limite && $processo->isRunning()) {
        $saida .= $processo->getIncrementalOutput();
        usleep(5000);
    }

    $entrada->write('GO '.sprintf('%.6F', microtime(true) + 0.1)."\n");
    $entrada->close();
    $processo->wait();

    expect($saida.$processo->getOutput())->toContain("READY\n")
        ->and($processo->getOutput())->toContain('"status":401');
})->group('Constituicao-V');

it('o pai aborta antes de truncar e de iniciar filhos quando o banco configurado não é reserva_facil_test (Constituição V)', function () {
    User::factory()->create();
    $configuracaoOriginal = config('database.connections.pgsql.database');

    try {
        config(['database.connections.pgsql.database' => 'reserva_facil']);

        $acoes = [
            'preparar' => fn () => Runner::preparar(),
            'limpar' => fn () => Runner::limpar(),
            'ambiente' => fn () => Runner::ambienteDosFilhos(),
            'executar' => fn () => Runner::executar([['token' => null, 'method' => 'GET', 'url' => '/api/me']]),
        ];

        foreach ($acoes as $nome => $acao) {
            expect($acao)->toThrow(RuntimeException::class, 'Guarda do banco de testes');
        }
    } finally {
        config(['database.connections.pgsql.database' => $configuracaoOriginal]);
    }

    // Nada foi truncado: o usuário criado antes continua lá, e a conexão efetiva segue no banco de testes.
    expect(DB::table('users')->count())->toBe(1)
        ->and(DB::selectOne('select current_database() as nome')->nome)->toBe('reserva_facil_test');
})->group('Constituicao-V');

it('o ambiente dos filhos nasce da configuração da conexão efetivamente resolvida pelo Laravel e exige o banco exato (Constituição V)', function () {
    $ambiente = Runner::ambienteDosFilhos();
    $efetiva = DB::connection()->getConfig();

    expect($ambiente['DB_DATABASE'])->toBe('reserva_facil_test')
        ->and($ambiente['DB_DATABASE'])->toBe($efetiva['database'])
        ->and($ambiente['DB_DATABASE'])->toBe(DB::connection()->getDatabaseName())
        ->and($ambiente['DB_DATABASE'])->toBe(DB::selectOne('select current_database() as nome')->nome)
        ->and($ambiente['DB_CONNECTION'])->toBe(DB::connection()->getName())
        ->and($ambiente['APP_ENV'])->toBe('testing')
        ->and($ambiente['DB_HOST'])->toBe((string) $efetiva['host'])
        ->and((int) $ambiente['DB_PORT'])->toBe((int) $efetiva['port'])
        ->and($ambiente['DB_USERNAME'])->toBe((string) $efetiva['username'])
        ->and($ambiente['DB_URL'])->toBe('')
        ->and(hash_equals((string) $efetiva['password'], $ambiente['DB_PASSWORD']))->toBeTrue();
})->group('Constituicao-V');

it('executar recusa um ambiente de filhos com banco diferente de reserva_facil_test antes de iniciar qualquer processo (Constituição V)', function () {
    expect(fn () => Runner::executar([['token' => null, 'method' => 'GET', 'url' => '/api/me']], ['DB_DATABASE' => 'reserva_facil']))
        ->toThrow(RuntimeException::class, 'Guarda do banco de testes');
})->group('Constituicao-V');

/*
| Diagnósticos de falhas dos filhos não vazam segredos. Os valores abaixo são FICTÍCIOS: nenhuma credencial real é usada
| ou impressa; as asserções comparam apenas booleanos.
*/

it('o sanitizador remove senhas, usuários, tokens Sanctum, Bearer e DSN com senha ANTES de truncar, mesmo no início do texto (Constituição V)', function () {
    $senha = 'senha-ficticia-Zx81';
    $texto = "{$senha} no começo. SQLSTATE[08006] password authentication failed for user \"usuario_ficticio\" "
        .'Authorization: Bearer 7|abcdefghijklmnopqrstuvwxyz0123456789ABCD token 12|ABCDEFGHIJKLMNOPQRSTUVWXYZ012345 '
        .'dsn pgsql://usuario_ficticio:segredo-dsn-77@host-ficticio:5432/banco password=outra-senha-99 '.str_repeat('x', 400);

    $limpo = SanitizadorDeDiagnostico::sanitizar($texto, [$senha, 'usuario_ficticio', 'host-ficticio']);
    $curto = mb_substr($limpo, 0, 300);

    foreach ([$senha, 'usuario_ficticio', 'host-ficticio', 'segredo-dsn-77', 'outra-senha-99', 'abcdefghijklmnopqrstuvwxyz0123456789ABCD', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ012345'] as $segredo) {
        expect(str_contains($limpo, $segredo))->toBeFalse()
            ->and(str_contains($curto, $segredo))->toBeFalse();
    }

    // O diagnóstico continua útil: a natureza do erro permanece legível.
    expect($limpo)->toContain('password authentication failed')
        ->and($limpo)->toContain('[removido]');
})->group('Constituicao-V');

it('o filho com credencial inválida fictícia falha com diagnóstico controlado, sem pilha, senha, usuário nem host (Constituição V)', function () {
    $efetiva = DB::connection()->getConfig();
    $fictificios = ['DB_USERNAME' => 'usuario_ficticio_qq', 'DB_PASSWORD' => 'senha-ficticia-qq-42'];

    [$codigo, $saida, $erro] = executarFilhoCru($fictificios);

    expect($codigo)->not->toBe(0)
        ->and($saida)->not->toContain('READY')
        ->and($erro)->toContain('concurrent_request: falha inesperada')
        ->and($erro)->not->toContain('Stack trace')
        ->and($erro)->not->toContain('#0 ');

    foreach (['senha-ficticia-qq-42', 'usuario_ficticio_qq', (string) $efetiva['password'], (string) $efetiva['username']] as $segredo) {
        expect(str_contains($erro, $segredo))->toBeFalse();
    }
})->group('Constituicao-V');

it('o runner, ao falhar por credencial inválida fictícia, lança uma mensagem sanitizada e útil (Constituição V)', function () {
    $efetiva = DB::connection()->getConfig();

    try {
        Runner::executar([['token' => null, 'method' => 'GET', 'url' => '/api/me']], ['DB_USERNAME' => 'usuario_ficticio_qq', 'DB_PASSWORD' => 'senha-ficticia-qq-42']);
        $mensagem = null;
    } catch (RuntimeException $e) {
        $mensagem = $e->getMessage();
    }

    expect($mensagem)->not->toBeNull()
        ->and($mensagem)->toContain('terminou antes de ficar pronto')
        ->and($mensagem)->toContain('falha inesperada');

    foreach (['senha-ficticia-qq-42', 'usuario_ficticio_qq', (string) $efetiva['password'], (string) $efetiva['username'], (string) $efetiva['host']] as $segredo) {
        expect(str_contains($mensagem, $segredo))->toBeFalse();
    }
})->group('Constituicao-V');
