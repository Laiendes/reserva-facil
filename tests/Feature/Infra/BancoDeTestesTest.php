<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/*
 * Guarda do banco de testes (Constituição V; Plano R9).
 * Estes testes não usam RefreshDatabase e não executam migrations: validam apenas
 * o nome do banco e a ordem de execução da guarda.
 */

it('aceita exatamente o banco reserva_facil_test', function () {
    TestCase::validarNomeDoBanco('reserva_facil_test');

    expect(TestCase::BANCO_DE_TESTES)->toBe('reserva_facil_test');
});

it('reprova qualquer nome diferente de reserva_facil_test', function (?string $nome) {
    expect(fn () => TestCase::validarNomeDoBanco($nome))
        ->toThrow(RuntimeException::class, 'Operação destrutiva bloqueada');
})->with([
    'banco de desenvolvimento' => 'reserva_facil',
    'sufixo extra' => 'reserva_facil_test2',
    'apenas sufixo _test' => 'x_test',
    'caixa diferente' => 'RESERVA_FACIL_TEST',
    'com espaço' => 'reserva_facil_test ',
    'vazio' => '',
    'nulo' => null,
]);

it('reprova a configuração quando o banco configurado não é o de testes', function () {
    $original = config('database.connections.pgsql.database');

    try {
        config(['database.connections.pgsql.database' => 'reserva_facil']);

        expect(fn () => TestCase::validarConfiguracaoDeTestes())
            ->toThrow(RuntimeException::class, 'configurado');
    } finally {
        config(['database.connections.pgsql.database' => $original]);
    }
});

it('reprova a configuração quando a conexão padrão não usa o driver pgsql', function () {
    $original = config('database.default');

    try {
        config(['database.default' => 'sqlite']);

        expect(fn () => TestCase::validarConfiguracaoDeTestes())
            ->toThrow(RuntimeException::class, 'pgsql');
    } finally {
        config(['database.default' => $original]);
    }
});

it('conecta somente ao PostgreSQL reserva_facil_test com as credenciais locais', function () {
    TestCase::validarConexaoDeTestes();

    expect(config('database.default'))->toBe('pgsql')
        ->and(DB::connection()->getDriverName())->toBe('pgsql')
        ->and(DB::selectOne('select current_database() as nome')->nome)->toBe('reserva_facil_test');
});

it('executa a guarda antes do RefreshDatabase, sem tocar no banco quando o nome é inválido', function () {
    $caso = new class('executar') extends TestCase
    {
        use RefreshDatabase;

        public static ?Application $aplicacao = null;

        /** @var list<string> */
        public array $eventos = [];

        protected function refreshApplication()
        {
            $this->app = self::$aplicacao;
        }

        protected function beforeRefreshingDatabase()
        {
            $this->eventos[] = 'hook-antes-da-migracao';
        }

        protected function refreshTestDatabase()
        {
            $this->eventos[] = 'migracao-simulada';
        }

        public function executar(): void
        {
            $this->refreshApplication();
            $this->setUpTraits();
        }
    };

    $caso::$aplicacao = $this->app;
    $original = config('database.connections.pgsql.database');

    try {
        config(['database.connections.pgsql.database' => 'reserva_facil']);
        DB::connection()->enableQueryLog();
        DB::connection()->flushQueryLog();

        expect(fn () => $caso->executar())->toThrow(RuntimeException::class, 'Operação destrutiva bloqueada')
            ->and($caso->eventos)->toBe([])
            ->and(DB::connection()->getQueryLog())->toBe([]);
    } finally {
        config(['database.connections.pgsql.database' => $original]);
        DB::connection()->disableQueryLog();
    }

    // Com o banco correto a guarda libera e só então o ciclo do RefreshDatabase começa.
    $caso->executar();

    expect($caso->eventos)->toBe(['hook-antes-da-migracao', 'migracao-simulada']);
});
