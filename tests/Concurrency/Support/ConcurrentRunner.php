<?php

namespace Tests\Concurrency\Support;

use App\Models\Space;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;
use Tests\Support\SanitizadorDeDiagnostico;
use Tests\TestCase;

/**
 * Orquestra os testes de concorrência real (Plano R10, T135): vários processos PHP independentes, cada um com a sua
 * conexão PostgreSQL, exercitando a pilha HTTP completa, largando todos juntos depois de uma barreira READY.
 *
 * Isolamento: toda operação destrutiva (truncation) e todo início de filhos é precedido de
 * TestCase::validarConexaoDeTestes() (nome EXATO "reserva_facil_test", configurado e conectado). O ambiente dos filhos é montado
 * explicitamente a partir da configuração efetiva da conexão do pai. Credenciais nunca são impressas.
 */
final class ConcurrentRunner
{
    /** Tabelas da aplicação limpas entre cenários (nunca `migrations` nem `cache`). */
    private const TABELAS = ['reservations', 'personal_access_tokens', 'spaces', 'users'];

    /** @var list<string> credenciais do ambiente da execução em curso, para sanitizar diagnósticos */
    private static array $segredosDaExecucao = [];

    private const TEMPO_MAXIMO_PRONTO = 40;

    private const TEMPO_MAXIMO_TOTAL = 60;

    private const ATRASO_DA_LARGADA = 0.3;

    /**
     * Guarda, esquema e limpeza. Os dados dos cenários são criados DEPOIS, sem transação envolvente (commitados).
     */
    public static function preparar(): void
    {
        TestCase::validarConexaoDeTestes();

        if (! Schema::hasTable('reservations')) {
            // Migração aditiva (não destrutiva) do banco de testes, somente depois da guarda.
            Artisan::call('migrate', ['--force' => true]);
        }

        self::truncar();
    }

    public static function limpar(): void
    {
        TestCase::validarConexaoDeTestes();
        self::truncar();
    }

    private static function truncar(): void
    {
        TestCase::validarConexaoDeTestes();

        DB::statement('TRUNCATE TABLE '.implode(', ', self::TABELAS).' RESTART IDENTITY CASCADE');
    }

    /**
     * Ambiente explícito dos filhos, derivado da conexão EFETIVA do pai (e não herdado do shell).
     *
     * @return array<string, string>
     */
    public static function ambienteDosFilhos(): array
    {
        TestCase::validarConexaoDeTestes();

        // Configuração da conexão EFETIVAMENTE resolvida pelo Laravel (não o array bruto de config/database.php, que pode
        // diferir após a resolução de URL, ambiente ou sobrescritas).
        $conexao = DB::connection();
        $efetiva = $conexao->getConfig();

        TestCase::validarNomeDoBanco($efetiva['database'] ?? null, 'efetivo da conexão resolvida');
        TestCase::validarNomeDoBanco($conexao->getDatabaseName(), 'da conexão resolvida (getDatabaseName)');

        return [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => (string) $conexao->getName(),
            'DB_HOST' => (string) (is_array($efetiva['host'] ?? null) ? $efetiva['host'][0] : ($efetiva['host'] ?? '')),
            'DB_PORT' => (string) ($efetiva['port'] ?? ''),
            'DB_DATABASE' => (string) $efetiva['database'],
            'DB_USERNAME' => (string) ($efetiva['username'] ?? ''),
            'DB_PASSWORD' => (string) ($efetiva['password'] ?? ''),
            'DB_URL' => '',
            'DATABASE_URL' => '',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'APP_MAINTENANCE_DRIVER' => 'file',
            'BCRYPT_ROUNDS' => '4',
        ];
    }

    /** Segredos conhecidos do pai, para sanitizar qualquer diagnóstico que mencione a conexão. */
    private static function segredosDoPai(): array
    {
        $efetiva = DB::connection()->getConfig();

        return array_filter([(string) ($efetiva['password'] ?? ''), (string) ($efetiva['username'] ?? ''), (string) (is_array($efetiva['host'] ?? null) ? $efetiva['host'][0] : ($efetiva['host'] ?? ''))]);
    }

    /** Diagnóstico seguro de uma saída de erro de filho: sanitiza primeiro e só depois trunca. */
    private static function diagnostico(string $texto, array $segredosExtras = []): string
    {
        return mb_substr(trim(SanitizadorDeDiagnostico::sanitizar($texto, [...self::segredosDoPai(), ...$segredosExtras])), 0, 300);
    }

    public static function caminhoDoFilho(): string
    {
        return dirname(__DIR__, 2).'/Support/concurrent_request.php';
    }

    /**
     * Usuário com token Sanctum real, commitado.
     *
     * @return array{0: User, 1: string}
     */
    public static function usuarioComToken(bool $admin = false): array
    {
        $usuario = $admin ? User::factory()->admin()->create() : User::factory()->create();

        return [$usuario, $usuario->createToken('concorrencia')->plainTextToken];
    }

    /** Espaço ativo com funcionamento amplo, commitado. */
    public static function espaco(string $abre = '08:00', string $fecha = '18:00'): Space
    {
        return Space::factory()->create(['opening_time' => $abre, 'closing_time' => $fecha, 'is_active' => true]);
    }

    /**
     * Dia local (Y-m-d) 10 dias à frente do relógio REAL do PostgreSQL: margem ampla e sem datas fixas.
     */
    public static function diaFuturo(int $diasDeMargem = 10): string
    {
        $agora = Carbon::parse(DB::selectOne('select clock_timestamp() as agora')->agora);

        return $agora->copy()->setTimezone(config('reservafacil.timezone', 'America/Fortaleza'))->addDays($diasDeMargem)->toDateString();
    }

    /** Corpo de criação de reserva com offset explícito do fuso de negócio (-03:00). */
    public static function corpoDeReserva(int $espacoId, string $dia, string $inicio, string $fim): array
    {
        return ['space_id' => $espacoId, 'starts_at' => "{$dia}T{$inicio}:00-03:00", 'ends_at' => "{$dia}T{$fim}:00-03:00"];
    }

    /**
     * Inicia um filho por requisição, espera READY de TODOS (barreira), libera a largada comum e coleta os resultados.
     *
     * @param  list<array{token: ?string, method: string, url: string, body?: array}>  $requisicoes
     * @param  array<string, string>  $sobrescritasDeAmbiente  uso exclusivo de testes de diagnóstico (ex.: credencial inválida
     *                                                         fictícia); o banco exato continua exigido
     * @return list<array{indice: int, status: int, code: ?string, body: mixed, started_at: float, finished_at: float}> na ordem das requisições
     */
    public static function executar(array $requisicoes, array $sobrescritasDeAmbiente = []): array
    {
        // Guarda ANTES de iniciar qualquer filho; confirma que os dados de apoio estão commitados (visíveis a outra conexão).
        $ambiente = $sobrescritasDeAmbiente + self::ambienteDosFilhos();
        TestCase::validarNomeDoBanco($ambiente['DB_DATABASE'] ?? null, 'do ambiente dos filhos');
        self::$segredosDaExecucao = array_values(array_filter([$ambiente['DB_PASSWORD'] ?? '', $ambiente['DB_USERNAME'] ?? '', $ambiente['DB_HOST'] ?? '']));
        self::confirmarDadosCommitados();

        $filhos = [];

        try {
            foreach ($requisicoes as $indice => $requisicao) {
                $entrada = new InputStream;
                $processo = new Process([PHP_BINARY, self::caminhoDoFilho()], dirname(__DIR__, 3), $ambiente, null, self::TEMPO_MAXIMO_TOTAL + self::TEMPO_MAXIMO_PRONTO);
                $processo->setInput($entrada);
                $processo->start();
                $entrada->write(json_encode($requisicao + ['body' => []])."\n");
                $filhos[$indice] = ['processo' => $processo, 'entrada' => $entrada, 'saida' => ''];
            }

            self::aguardarProntos($filhos);

            // Largada comum: o mesmo instante absoluto para todos os filhos já prontos.
            $largada = microtime(true) + self::ATRASO_DA_LARGADA;

            foreach ($filhos as $filho) {
                $filho['entrada']->write('GO '.sprintf('%.6F', $largada)."\n");
            }

            // O Symfony Process só entrega o stdin pendente quando o processo é "bombeado": faz isso em todos os filhos
            // até o instante da largada, para que todos já tenham recebido o GO muito antes dele.
            while (microtime(true) < $largada - 0.05) {
                foreach ($filhos as &$filho) {
                    $filho['saida'] .= $filho['processo']->getIncrementalOutput();
                }
                unset($filho);

                usleep(2000);
            }

            return self::coletar($filhos);
        } finally {
            foreach ($filhos as $filho) {
                $filho['entrada']->close();

                if ($filho['processo']->isRunning()) {
                    $filho['processo']->stop(2);
                }
            }
        }
    }

    /** Todos os filhos iniciados apenas por este teste devem escrever READY dentro do prazo, sem terminar antes. */
    private static function aguardarProntos(array &$filhos): void
    {
        $limite = microtime(true) + self::TEMPO_MAXIMO_PRONTO;

        while (true) {
            $prontos = 0;

            foreach ($filhos as $indice => &$filho) {
                $filho['saida'] .= $filho['processo']->getIncrementalOutput();

                if (str_contains($filho['saida'], "READY\n")) {
                    $prontos++;
                } elseif (! $filho['processo']->isRunning()) {
                    throw new RuntimeException(sprintf('O processo filho %d terminou antes de ficar pronto (código %s): %s', $indice, (string) $filho['processo']->getExitCode(), self::diagnostico($filho['processo']->getErrorOutput(), self::$segredosDaExecucao)));
                }
            }
            unset($filho);

            if ($prontos === count($filhos)) {
                return;
            }

            if (microtime(true) > $limite) {
                throw new RuntimeException(sprintf('Tempo esgotado esperando READY: %d de %d filhos prontos.', $prontos, count($filhos)));
            }

            usleep(5000);
        }
    }

    /** @return list<array<string, mixed>> */
    private static function coletar(array $filhos): array
    {
        $limite = microtime(true) + self::TEMPO_MAXIMO_TOTAL;
        $resultados = [];

        foreach ($filhos as $indice => &$filho) {
            while (! preg_match('/^RESULT (.+)$/m', $filho['saida'], $achado)) {
                if (microtime(true) > $limite) {
                    throw new RuntimeException("Tempo esgotado esperando o resultado do filho {$indice}.");
                }

                if (! $filho['processo']->isRunning()) {
                    $filho['saida'] .= $filho['processo']->getIncrementalOutput();

                    if (! preg_match('/^RESULT (.+)$/m', $filho['saida'], $achado)) {
                        throw new RuntimeException(sprintf('O filho %d terminou sem resultado (código %s): %s', $indice, (string) $filho['processo']->getExitCode(), self::diagnostico($filho['processo']->getErrorOutput(), self::$segredosDaExecucao)));
                    }

                    break;
                }

                usleep(5000);
                $filho['saida'] .= $filho['processo']->getIncrementalOutput();
            }

            $resultados[] = ['indice' => $indice] + json_decode($achado[1], true, flags: JSON_THROW_ON_ERROR);
        }
        unset($filho);

        return $resultados;
    }

    /** Dados de apoio precisam estar commitados: uma conexão NOVA e independente do pai os enxerga. */
    private static function confirmarDadosCommitados(): void
    {
        $conexao = config('database.default');
        $configuracao = config("database.connections.{$conexao}");
        config(["database.connections.{$conexao}_verificacao" => $configuracao]);

        $independente = DB::connection("{$conexao}_verificacao");

        try {
            if ($independente->selectOne('select current_database() as nome')->nome !== TestCase::BANCO_DE_TESTES) {
                throw new RuntimeException('A conexão de verificação não está em reserva_facil_test.');
            }

            if ($independente->table('users')->count() !== DB::table('users')->count() || DB::transactionLevel() !== 0) {
                throw new RuntimeException('Os dados de apoio não estão commitados (há transação aberta ou a outra conexão não os vê).');
            }
        } finally {
            DB::purge("{$conexao}_verificacao");
        }
    }

    /**
     * Metadados de sincronismo: todos largaram antes de qualquer um terminar (execução de fato simultânea).
     *
     * @param  list<array{started_at: float, finished_at: float}>  $resultados
     */
    public static function simultaneos(array $resultados): bool
    {
        return max(array_column($resultados, 'started_at')) < min(array_column($resultados, 'finished_at'));
    }

    /** Quantidade de pares de reservas confirmadas do mesmo espaço com intervalos [início, fim) sobrepostos. */
    public static function sobreposicoesConfirmadas(): int
    {
        return (int) DB::selectOne(<<<'SQL'
            select count(*) as total
            from reservations a
            join reservations b on a.space_id = b.space_id and a.id < b.id
            where a.status = 'confirmed' and b.status = 'confirmed'
              and tstzrange(a.starts_at, a.ends_at, '[)') && tstzrange(b.starts_at, b.ends_at, '[)')
        SQL)->total;
    }

    /**
     * Contagem de status HTTP e códigos de erro, ordenados.
     *
     * @param  list<array{status: int, code: ?string}>  $resultados
     * @return list<string> ex.: ["201", "409:reservation_conflict"]
     */
    public static function assinaturas(array $resultados): array
    {
        $assinaturas = array_map(fn (array $r) => $r['status'].($r['code'] ? ':'.$r['code'] : ''), $resultados);
        sort($assinaturas);

        return $assinaturas;
    }

    /**
     * Registra (sem tokens, corpos nem credenciais) o resultado de uma rodada em storage/logs, para a evidência da Fase 14.
     *
     * @param  list<array{status: int, code: ?string, started_at: float, finished_at: float}>  $resultados
     */
    public static function registrar(string $cenario, array $resultados, string $desfecho = ''): void
    {
        $inicio = min(array_column($resultados, 'started_at'));

        file_put_contents(storage_path('logs/concurrency-results.jsonl'), json_encode([
            'cenario' => $cenario,
            'desfecho' => $desfecho,
            'resultados' => self::assinaturas($resultados),
            'largada_dispersao_ms' => round((max(array_column($resultados, 'started_at')) - $inicio) * 1000, 2),
            'simultaneos' => self::simultaneos($resultados),
        ], JSON_UNESCAPED_UNICODE)."\n", FILE_APPEND);
    }
}
