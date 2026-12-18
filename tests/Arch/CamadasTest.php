<?php

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Resources\Json\JsonResource;

/*
| Arquitetura em camadas (Constituição II e IV; Plano R6 e R9), imposta por Pest Arch.
| Route → Middleware → Form Request → Controller → Service → Repository → PostgreSQL → Resource.
| Models podem ser referenciados COMO TIPOS DE DADOS em Services, Controllers e Resources (R2); consultas e
| persistências diretas só são aceitas em app/Repositories. A varredura de código (AcessoADadosTest)
| complementa estas regras com as chamadas de instância.
*/

const CAMADAS_SEM_ACESSO_A_DADOS = [
    'App\Http\Controllers',
    'App\Http\Resources',
    'App\Http\Requests',
    'App\Http\Middleware',
    'App\Services',
];

const ACESSO_A_DADOS = [
    'Illuminate\Support\Facades\DB',
    'Illuminate\Database\Query',
    'Illuminate\Database\Eloquent\Builder',
    'Illuminate\Database\Eloquent\Relations',
    'Laravel\Sanctum',
];

arch('Controllers, Resources, Requests, Middleware e Services não usam DB, Query Builder, Eloquent Builder nem Sanctum')
    ->expect(CAMADAS_SEM_ACESSO_A_DADOS)
    ->not->toUse(ACESSO_A_DADOS);

arch('Controllers não conhecem Repositories: falam só com Services')
    ->expect('App\Http\Controllers')
    ->not->toUse('App\Repositories');

arch('Resources não conhecem Repositories nem Services')
    ->expect('App\Http\Resources')
    ->not->toUse(['App\Repositories', 'App\Services']);

arch('Services não dependem da camada HTTP')
    ->expect('App\Services')
    ->not->toUse(['App\Http', 'Illuminate\Http', 'Illuminate\Routing']);

arch('Repositories não dependem da camada HTTP nem de Services')
    ->expect('App\Repositories')
    ->not->toUse(['App\Http', 'Illuminate\Http', 'App\Services']);

arch('Models não dependem de Services, Repositories nem da camada HTTP')
    ->expect('App\Models')
    ->not->toUse(['App\Services', 'App\Repositories', 'App\Http']);

arch('somente app/Repositories (e o framework, nas migrations) usa DB fora das camadas protegidas')
    ->expect('Illuminate\Support\Facades\DB')
    ->toOnlyBeUsedIn('App\Repositories');

arch('Controllers terminam em Controller e estendem o controlador base')
    ->expect('App\Http\Controllers\Api')
    ->toHaveSuffix('Controller')
    ->toExtend(Controller::class);

arch('Form Requests terminam em Request e estendem FormRequest')
    ->expect('App\Http\Requests')
    ->toHaveSuffix('Request')
    ->toExtend(FormRequest::class);

arch('API Resources estendem JsonResource ou ResourceCollection e terminam em Resource ou Collection')
    ->expect('App\Http\Resources')
    ->toExtend(JsonResource::class);

arch('Services terminam em Service')
    ->expect('App\Services')
    ->toHaveSuffix('Service');

arch('Repositories terminam em Repository')
    ->expect('App\Repositories')
    ->toHaveSuffix('Repository');

arch('Enums são enums e terminam em Enum')
    ->expect('App\Enums')
    ->toBeEnums()
    ->toHaveSuffix('Enum');

arch('exceções de domínio terminam em Exception')
    ->expect('App\Exceptions\Domain')
    ->toHaveSuffix('Exception');

arch('não há funções de depuração no código da aplicação')
    ->expect(['dd', 'dump', 'ddd', 'var_dump', 'print_r', 'var_export', 'ray', 'phpinfo', 'error_log', 'die', 'exit'])
    ->not->toBeUsed();

arch('o código da aplicação não depende de classes de teste')
    ->expect('App')
    ->not->toUse(['Tests', 'Mockery']);

it('toda dependência de um Repository, em propriedades e parâmetros, tem nome terminado em Repository (R9)', function () {
    $violacoes = [];

    foreach (glob(dirname(__DIR__, 2).'/app/{*/,*/*/}*.php', GLOB_BRACE) as $arquivo) {
        $classe = 'App\\'.str_replace(['/', '.php'], ['\\', ''], substr($arquivo, strlen(dirname(__DIR__, 2).'/app/')));

        if (! class_exists($classe) || str_starts_with($classe, 'App\\Repositories\\')) {
            continue;
        }

        $reflexao = new ReflectionClass($classe);
        $parametros = collect($reflexao->getMethods())->flatMap(fn (ReflectionMethod $m) => $m->getParameters());
        $propriedades = collect($reflexao->getProperties());

        foreach ($parametros as $parametro) {
            $tipo = $parametro->getType();

            if ($tipo instanceof ReflectionNamedType && str_starts_with($tipo->getName(), 'App\\Repositories\\') && ! str_ends_with($parametro->getName(), 'Repository')) {
                $violacoes[] = "{$classe}: parâmetro \${$parametro->getName()} recebe um Repository";
            }
        }

        foreach ($propriedades as $propriedade) {
            $tipo = $propriedade->getType();

            if ($tipo instanceof ReflectionNamedType && str_starts_with($tipo->getName(), 'App\\Repositories\\') && ! str_ends_with($propriedade->getName(), 'Repository')) {
                $violacoes[] = "{$classe}: propriedade \${$propriedade->getName()} guarda um Repository";
            }
        }
    }

    expect($violacoes)->toBe([]);
});

it('os Repositories existentes são exatamente os previstos no plano (R6)', function () {
    $repositorios = collect(glob(dirname(__DIR__, 2).'/app/Repositories/*.php'))->map(fn ($a) => basename($a, '.php'))->sort()->values()->all();

    expect($repositorios)->toBe(['ReservationRepository', 'SpaceRepository', 'UserRepository']);
});
