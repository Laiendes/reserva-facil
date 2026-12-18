<?php

use App\Models\Space;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Concurrency\Support\ConcurrentRunner as Runner;
use Tests\TestCase;

/*
| Proteção independente da Exclusion Constraint `reservations_no_overlap_exclude` (RN-06, RN-09; R1 e R10), sem a aplicação:
| duas conexões PostgreSQL independentes (cada uma uma sessão própria), dados commitados. Os INSERTs diretos são fixtures de
| teste: a restrição não é desabilitada, alterada nem substituída.
*/

/** Abre uma conexão nova e independente, com a mesma configuração efetiva (e o mesmo banco de testes exato). */
function conexaoIndependente(string $nome): Connection
{
    $padrao = config('database.default');
    config(["database.connections.{$nome}" => config("database.connections.{$padrao}")]);
    $conexao = DB::connection($nome);

    TestCase::validarNomeDoBanco($conexao->selectOne('select current_database() as nome')->nome, "conectado ({$nome})");

    return $conexao;
}

function inserirReserva(Connection $conexao, int $espacoId, int $usuarioId, string $inicio, string $fim, string $status = 'confirmed'): void
{
    $conexao->table('reservations')->insert([
        'space_id' => $espacoId,
        'user_id' => $usuarioId,
        'starts_at' => $inicio,
        'ends_at' => $fim,
        'status' => $status,
        'cancelled_at' => $status === 'cancelled' ? $inicio : null,
        'created_at' => $inicio,
        'updated_at' => $inicio,
    ]);
}

function sqlstateDe(Throwable $e): ?string
{
    return $e instanceof QueryException ? ($e->errorInfo[0] ?? null) : null;
}

/** Executa e devolve o SQLSTATE do erro (ou null se a operação foi aceita). */
function tentar(callable $operacao): ?string
{
    try {
        $operacao();

        return null;
    } catch (Throwable $e) {
        return sqlstateDe($e) ?? get_class($e);
    }
}

beforeEach(function () {
    $this->espaco = Runner::espaco();
    $this->usuario = User::factory()->create();
    $this->a = conexaoIndependente('pgsql_sessao_a');
    $this->b = conexaoIndependente('pgsql_sessao_b');
});

afterEach(function () {
    foreach (['pgsql_sessao_a', 'pgsql_sessao_b'] as $nome) {
        $conexao = DB::connection($nome);

        while ($conexao->transactionLevel() > 0) {
            $conexao->rollBack();
        }

        DB::purge($nome);
    }
});

// Instantes fixos no futuro distante do banco, só para as fixtures: a restrição não depende do relógio.
const DIA_DA_RESTRICAO = '2090-03-10';

function instante(string $hora): string
{
    return DIA_DA_RESTRICAO." {$hora}:00+00";
}

it('as duas conexões são sessões distintas do mesmo banco reserva_facil_test (RN-09)', function () {
    $pidA = $this->a->selectOne('select pg_backend_pid() as pid, current_database() as banco');
    $pidB = $this->b->selectOne('select pg_backend_pid() as pid, current_database() as banco');
    $pidPai = DB::selectOne('select pg_backend_pid() as pid')->pid;

    expect($pidA->banco)->toBe('reserva_facil_test')
        ->and($pidB->banco)->toBe('reserva_facil_test')
        ->and(count(array_unique([$pidA->pid, $pidB->pid, $pidPai])))->toBe(3);
})->group('RN-09');

it('uma reserva sobreposta a uma confirmada e commitada é rejeitada pelo banco com SQLSTATE 23P01 (RN-06, RN-09)', function () {
    inserirReserva($this->a, $this->espaco->id, $this->usuario->id, instante('10:00'), instante('11:00'));

    $estado = tentar(fn () => inserirReserva($this->b, $this->espaco->id, $this->usuario->id, instante('10:30'), instante('11:30')));
    $contido = tentar(fn () => inserirReserva($this->b, $this->espaco->id, $this->usuario->id, instante('10:15'), instante('10:45')));
    $identico = tentar(fn () => inserirReserva($this->b, $this->espaco->id, $this->usuario->id, instante('10:00'), instante('11:00')));

    expect($estado)->toBe('23P01')
        ->and($contido)->toBe('23P01')
        ->and($identico)->toBe('23P01')
        ->and(DB::table('reservations')->count())->toBe(1)
        ->and(Runner::sobreposicoesConfirmadas())->toBe(0);
})->group('RN-06', 'RN-09');

it('uma reserva adjacente e uma sobreposta mas cancelada são aceitas, e o espaço distinto não conflita (RN-06)', function () {
    inserirReserva($this->a, $this->espaco->id, $this->usuario->id, instante('10:00'), instante('11:00'));

    $adjacenteDepois = tentar(fn () => inserirReserva($this->b, $this->espaco->id, $this->usuario->id, instante('11:00'), instante('12:00')));
    $adjacenteAntes = tentar(fn () => inserirReserva($this->b, $this->espaco->id, $this->usuario->id, instante('09:00'), instante('10:00')));
    $cancelada = tentar(fn () => inserirReserva($this->b, $this->espaco->id, $this->usuario->id, instante('10:15'), instante('10:45'), 'cancelled'));
    $outroEspaco = Space::factory()->create();
    $espacoDistinto = tentar(fn () => inserirReserva($this->b, $outroEspaco->id, $this->usuario->id, instante('10:00'), instante('11:00')));

    expect([$adjacenteDepois, $adjacenteAntes, $cancelada, $espacoDistinto])->toBe([null, null, null, null])
        ->and(DB::table('reservations')->where('status', 'confirmed')->count())->toBe(4)
        ->and(Runner::sobreposicoesConfirmadas())->toBe(0);
})->group('RN-06');

it('com a transação da conexão A aberta, a conexão B conflitante espera e falha com 55P03 pelo lock_timeout; após o rollback de A, B é aceita (RN-06, RN-09)', function () {
    $this->a->beginTransaction();
    inserirReserva($this->a, $this->espaco->id, $this->usuario->id, instante('13:00'), instante('14:00'));

    // A ainda não commitou: B não enxerga a linha, mas a Exclusion Constraint a faz esperar pela transação de A.
    expect(DB::table('reservations')->count())->toBe(0);

    $this->b->statement("SET lock_timeout = '500ms'");
    $inicio = microtime(true);
    $durante = tentar(fn () => inserirReserva($this->b, $this->espaco->id, $this->usuario->id, instante('13:30'), instante('14:30')));
    $esperou = microtime(true) - $inicio;

    expect($durante)->toBe('55P03')
        ->and($esperou)->toBeGreaterThanOrEqual(0.4)    // de fato esperou pelo lock, em vez de falhar na hora
        ->and($esperou)->toBeLessThan(5.0);

    $this->a->rollBack();

    $depois = tentar(fn () => inserirReserva($this->b, $this->espaco->id, $this->usuario->id, instante('13:30'), instante('14:30')));

    expect($depois)->toBeNull()
        ->and(DB::table('reservations')->count())->toBe(1)
        ->and(Runner::sobreposicoesConfirmadas())->toBe(0);
})->group('RN-06', 'RN-09');
