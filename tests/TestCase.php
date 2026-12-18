<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\DB;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Único banco em que a suíte pode executar migrações, truncation ou qualquer operação destrutiva.
     */
    public const BANCO_DE_TESTES = 'reserva_facil_test';

    /**
     * Falha se o nome não for exatamente o banco de testes (não basta o sufixo "_test").
     */
    public static function validarNomeDoBanco(?string $nome, string $origem = 'configurado'): void
    {
        if ($nome !== self::BANCO_DE_TESTES) {
            throw new RuntimeException(sprintf(
                'Guarda do banco de testes: o banco %s é "%s", mas somente "%s" é permitido. Operação destrutiva bloqueada.',
                $origem,
                (string) $nome,
                self::BANCO_DE_TESTES,
            ));
        }
    }

    /**
     * Valida a configuração (sem consultar o banco): conexão padrão pgsql e nome exato do banco.
     */
    public static function validarConfiguracaoDeTestes(): void
    {
        $conexao = config('database.default');

        if (config("database.connections.{$conexao}.driver") !== 'pgsql') {
            throw new RuntimeException('Guarda do banco de testes: a conexão padrão deve usar o driver pgsql. Operação destrutiva bloqueada.');
        }

        self::validarNomeDoBanco(config("database.connections.{$conexao}.database"), 'configurado');
    }

    /**
     * Valida a configuração e o banco efetivamente conectado (SELECT current_database()).
     * Também deve ser chamada antes de qualquer migrate/truncate fora do ciclo do TestCase (ex.: concorrência).
     */
    public static function validarConexaoDeTestes(): void
    {
        self::validarConfiguracaoDeTestes();

        $registro = DB::connection(config('database.default'))->selectOne('select current_database() as nome');

        self::validarNomeDoBanco($registro->nome ?? null, 'conectado (current_database())');
    }

    /**
     * Guarda (a): roda assim que o framework é inicializado, antes de qualquer trait de banco.
     */
    protected function refreshApplication()
    {
        parent::refreshApplication();

        self::validarConfiguracaoDeTestes();
    }

    /**
     * Guarda (b): roda antes de RefreshDatabase/DatabaseTruncation/DatabaseMigrations (e dos seus hooks),
     * que só são acionados dentro de parent::setUpTraits().
     *
     * Os hooks beforeRefreshingDatabase()/beforeTruncatingDatabase() não servem para a guarda: as traits
     * do Laravel, aplicadas à classe filha gerada pelo Pest, sobrescrevem métodos de mesmo nome definidos aqui.
     */
    protected function setUpTraits()
    {
        self::validarConexaoDeTestes();

        return parent::setUpTraits();
    }
}
