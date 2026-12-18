<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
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
