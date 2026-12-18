<?php

/*
| Processo filho dos testes de concorrência real (Plano R10, T134).
|
| Protocolo (stdin/stdout, uma linha por mensagem):
|   1. stdin  : JSON da requisição {"token", "method", "url", "body"}
|   2. stdout : "READY" (aplicação inicializada, conexão aberta, banco confirmado)
|   3. stdin  : "GO <instante absoluto em microtime(true)>"
|   4. stdout : "RESULT <json {status, code, body, started_at, finished_at}>"
|
| O processo RECUSA-SE a executar fora do banco exato reserva_facil_test: a verificação ocorre antes de READY
| e nenhuma requisição é despachada sem ela. Credenciais nunca são impressas.
*/

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\Support\SanitizadorDeDiagnostico;

const BANCO_PERMITIDO = 'reserva_facil_test';

function abortar(string $mensagem, int $codigo = 2): never
{
    fwrite(STDERR, 'concurrent_request: '.$mensagem."\n");
    exit($codigo);
}

if (getenv('APP_ENV') !== 'testing') {
    abortar('APP_ENV deve ser "testing".');
}

if (getenv('DB_DATABASE') !== BANCO_PERMITIDO) {
    abortar('DB_DATABASE recebido não é "'.BANCO_PERMITIDO.'"; execução recusada.');
}

$raiz = dirname(__DIR__, 2);
require $raiz.'/vendor/autoload.php';

// Falhas inesperadas (conexão, bootstrap, erros fatais) viram um diagnóstico CONTROLADO e sanitizado: nunca a pilha com
// argumentos (que poderia trazer a senha do banco) nem a saída padrão de erros do PHP.
ini_set('display_errors', '0');
ini_set('log_errors', '0');
ini_set('zend.exception_ignore_args', '1');

set_exception_handler(function (Throwable $e): never {
    fwrite(STDERR, 'concurrent_request: falha inesperada: '.SanitizadorDeDiagnostico::resumirExcecao($e)."\n");
    exit(1);
});

register_shutdown_function(function (): void {
    $erro = error_get_last();

    if ($erro !== null && in_array($erro['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        fwrite(STDERR, 'concurrent_request: erro fatal: '.mb_substr(SanitizadorDeDiagnostico::sanitizar($erro['message']), 0, 300)."\n");
    }
});

// O Laravel substitui o handler de exceções ao inicializar; por isso o fluxo inteiro fica sob try/catch próprio.
try {
    $linha = fgets(STDIN);
    $trabalho = $linha === false ? null : json_decode($linha, true);

    if (! is_array($trabalho) || ! isset($trabalho['method'], $trabalho['url'])) {
        abortar('requisição inválida recebida por stdin.');
    }

    $app = require $raiz.'/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();

    if (config('database.connections.'.config('database.default').'.database') !== BANCO_PERMITIDO) {
        abortar('a configuração efetiva do banco não é "'.BANCO_PERMITIDO.'"; execução recusada.');
    }

    // Abre a conexão (própria deste processo) e reconfirma o banco efetivamente conectado.
    $conectado = DB::selectOne('select current_database() as nome')->nome ?? null;

    if ($conectado !== BANCO_PERMITIDO) {
        abortar('current_database() não é "'.BANCO_PERMITIDO.'"; execução recusada.');
    }

    $corpo = $trabalho['body'] ?? [];
    $servidor = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];

    if (! empty($trabalho['token'])) {
        $servidor['HTTP_AUTHORIZATION'] = 'Bearer '.$trabalho['token'];
    }

    $requisicao = Request::create($trabalho['url'], $trabalho['method'], [], [], [], $servidor, $corpo === [] ? null : json_encode($corpo));

    fwrite(STDOUT, "READY\n");
    fflush(STDOUT);

    $comando = fgets(STDIN);

    if ($comando === false || ! str_starts_with($comando, 'GO ')) {
        abortar('largada não recebida.');
    }

    $largada = (float) substr(trim($comando), 3);

    // Espera ativa até o instante absoluto combinado: todos os filhos despacham praticamente juntos.
    while (microtime(true) < $largada) {
    }

    $inicio = microtime(true);
    $resposta = $kernel->handle($requisicao);
    $fim = microtime(true);

    $conteudo = json_decode($resposta->getContent(), true);

    fwrite(STDOUT, 'RESULT '.json_encode([
        'status' => $resposta->getStatusCode(),
        'code' => is_array($conteudo) ? ($conteudo['code'] ?? null) : null,
        'body' => $conteudo,
        'started_at' => $inicio,
        'finished_at' => $fim,
    ])."\n");
    fflush(STDOUT);

    $kernel->terminate($requisicao, $resposta);
} catch (Throwable $e) {
    fwrite(STDERR, 'concurrent_request: falha inesperada: '.SanitizadorDeDiagnostico::resumirExcecao($e)."\n");
    exit(1);
}
