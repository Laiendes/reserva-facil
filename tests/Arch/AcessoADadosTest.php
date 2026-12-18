<?php

use App\Repositories\ReservationRepository;
use Tests\Support\AnalisadorDeCamadas;

/*
| Varredura complementar de código (Plano R9, R2, R6 e R14; Constituição II): só app/Repositories acessa dados.
| Pest Arch (CamadasTest) impõe as dependências; aqui se procuram operações diretas de dados nas demais camadas.
| A convenção de nomes ("...Repository") evita falsos positivos, mas NÃO substitui a revisão das responsabilidades.
| Nota: o acesso tardio a uma relação não carregada (`$reserva->space`) não é detectável estaticamente; é
| coberto pelos testes de N+1 das listagens (US-07 e US-09) e pelo carregamento antecipado nos Repositories.
*/

function arquivosForaDosRepositories(): array
{
    $diretorios = ['Services', 'Http/Controllers', 'Http/Resources', 'Http/Requests', 'Http/Middleware', 'Console', 'Providers', 'Rules', 'Support', 'Exceptions'];
    $arquivos = [];

    foreach ($diretorios as $diretorio) {
        foreach (glob(dirname(__DIR__, 2).'/app/'.$diretorio.'/{,*/,*/*/}*.php', GLOB_BRACE) as $arquivo) {
            $arquivos[$arquivo] = $arquivo;
        }
    }

    return array_values($arquivos);
}

it('não há operação direta de dados, tokens ou transação fora dos Repositories (Constituição II, R2, R6)', function () {
    $arquivos = arquivosForaDosRepositories();

    expect($arquivos)->not->toBeEmpty()
        ->and((new AnalisadorDeCamadas)->varrer($arquivos))->toBe([]);
});

it('a varredura cobre Services, Controllers, Resources, Requests e Middleware existentes (R9)', function () {
    $encontrados = collect(arquivosForaDosRepositories())->map(fn ($a) => basename($a));

    expect($encontrados)->toContain('ReservationService.php', 'AvailabilityService.php', 'SpaceService.php', 'AuthService.php')
        ->and($encontrados)->toContain('ReservationController.php', 'AdminReservationController.php', 'AuthController.php')
        ->and($encontrados)->toContain('ReservationResource.php', 'AdminListReservationsRequest.php', 'EnsureUserIsAdmin.php');
});

it('detecta operações diretas de dados quando elas existem: a varredura reprova violações (R9)', function (string $codigo, string $esperado) {
    $violacoes = (new AnalisadorDeCamadas)->varrerCodigo($codigo);

    expect($violacoes)->not->toBeEmpty()
        ->and(implode("\n", $violacoes))->toContain($esperado);
})->with([
    'chamada estática em Model' => ["<?php\nuse App\\Models\\Space;\nclass S { function f() { return Space::query()->get(); } }", 'Space::query()'],
    'Model::find' => ["<?php\nuse App\\Models\\User;\nclass S { function f() { return User::find(1); } }", 'User::find()'],
    'facade DB' => ["<?php\nclass S { function f() { DB::transaction(fn () => 1); } }", 'DB::transaction'],
    'save em Model' => ["<?php\nclass S { function f(\$reserva) { \$reserva->save(); } }", '->save()'],
    'update em Model' => ["<?php\nclass S { function f(\$espaco) { \$espaco->update(['name' => 'x']); } }", '->update()'],
    'delete em Model' => ["<?php\nclass S { function f(\$espaco) { \$espaco->delete(); } }", '->delete()'],
    'fill em Model' => ["<?php\nclass S { function f(\$espaco) { \$espaco->fill([]); } }", '->fill()'],
    'load de relação' => ["<?php\nclass S { function f(\$reserva) { \$reserva->load('space'); } }", '->load()'],
    'refresh' => ["<?php\nclass S { function f(\$reserva) { \$reserva->refresh(); } }", '->refresh()'],
    'tokens do Sanctum' => ["<?php\nclass S { function f(\$usuario) { \$usuario->tokens()->delete(); } }", '->tokens()'],
    'createToken' => ["<?php\nclass S { function f(\$usuario) { return \$usuario->createToken('x'); } }", '->createToken()'],
    'currentAccessToken' => ["<?php\nclass S { function f(\$request) { \$request->user()->currentAccessToken()->delete(); } }", '->currentAccessToken()'],
    'newQuery' => ["<?php\nclass S { function f(\$modelo) { return \$modelo->newQuery(); } }", '->newQuery()'],
    'lock' => ["<?php\nclass S { function f(\$consulta) { return \$consulta->lockForUpdate(); } }", '->lockForUpdate()'],
    'receptor de outro tipo, mesmo com nome parecido' => ["<?php\nclass S { function f() { \$this->serviceCache->update(1); } }", '->update()'],
    'receptor parecido, mas que não termina em Repository' => ["<?php\nclass S { function f() { \$this->repositoryCache->update(1); } }", '->update()'],
    'save em receptor terminado em Service' => ["<?php\nclass C { function f() { \$this->spaceService->save(); } }", '->save()'],
    'createToken em receptor terminado em Service' => ["<?php\nclass C { function f() { return \$this->authService->createToken('x'); } }", '->createToken()'],
    'load em receptor terminado em Service' => ["<?php\nclass C { function f(\$reservationService) { \$reservationService->load('space'); } }", '->load()'],
    'newQuery em receptor terminado em Service' => ["<?php\nclass C { function f(\$spaceService) { return \$spaceService->newQuery(); } }", '->newQuery()'],
    'Model atribuído a variável terminada em Service (update)' => ["<?php\nuse App\\Models\\Space;\nclass C { function f() { \$spaceService = new Space; \$spaceService->update(['name' => 'x']); } }", '->update()'],
    'Model buscado em variável terminada em Service (create)' => ["<?php\nuse App\\Models\\Space;\nclass C { function f() { \$spaceService = Space::find(1); \$spaceService->create([]); } }", '->create()'],
    'Model tipado em parâmetro terminado em Service' => ["<?php\nuse App\\Models\\Space;\nclass C { function f(Space \$spaceService) { \$spaceService->update([]); } }", '->update()'],
    'Model em variável terminada em Repository' => ["<?php\nuse App\\Models\\Space;\nclass C { function f(Space \$spaceRepository) { \$spaceRepository->save(); } }", '->save()'],
    'cadeia em várias linhas' => ["<?php\nclass S { function f(\$r) {\n\$r->user()\n   ->tokens(); } }", '->tokens()'],
]);

it('não produz falsos positivos para Models como tipos, atributos, chamadas a Repositories e comentários (R9)', function (string $codigo) {
    expect((new AnalisadorDeCamadas)->varrerCodigo($codigo))->toBe([]);
})->with([
    'Model como tipo e leitura de atributos' => ["<?php\nuse App\\Models\\Space;\nuse App\\Models\\User;\nclass S { function f(User \$a, Space \$e): Space { return \$e->is_active ? \$e : throw new \\Exception(\$a->id); } }"],
    'Model::class' => ["<?php\nuse App\\Models\\Space;\nclass S { function f() { return Space::class; } }"],
    'chamadas a Repositories injetados' => ["<?php\nclass S { function f() { \$this->spaceRepository->update(1, []); \$this->userRepository->create([]); \$this->reservationRepository->cancelIfEligible(1); \$this->userRepository->issueToken(\$u); } }"],
    'Controller chamando Services de negócio' => ["<?php\nclass C { function f() { \$this->spaceService->update(1, []); return R::make(\$this->reservationService->create(\$u, [])); } }"],
    'chamada a Repository em várias linhas' => ["<?php\nclass S { function f() { return \$this->reservationRepository\n    ->update(1); } }"],
    'comentário e docblock com chamadas proibidas' => ["<?php\nclass S {\n/** Usa \$x->save() e DB::transaction. */\nfunction f() { // \$y->update()\n return 1; } }"],
    'texto entre aspas' => ["<?php\nclass S { function f() { return 'DB::transaction e ->save()'; } }"],
    'Enum e coleções' => ["<?php\nclass S { function f(\$c) { return ReservationStatusEnum::Confirmed->value.\$c->map(fn (\$i) => \$i)->first(); } }"],
    'Request::query de string de consulta não é Eloquent' => ["<?php\nclass S { function f(\$request) { return \$request->query('page'); } }"],
]);

it('o cancelamento do Repository lê o relógio do banco uma só vez, depois do lock, e antes do UPDATE; sem now() (R14)', function () {
    $metodo = new ReflectionMethod(ReservationRepository::class, 'cancelIfEligible');
    $fonte = implode('', array_slice(file($metodo->getFileName()), $metodo->getStartLine() - 1, $metodo->getEndLine() - $metodo->getStartLine() + 1));
    $codigo = preg_replace(['#/\*.*?\*/#s', '#//[^\n]*#'], '', $fonte);

    $lock = strpos($codigo, 'lockForUpdate');
    $relogio = strpos($codigo, 'clock_timestamp()');
    $atualizacao = strpos($codigo, '->update(');

    expect(preg_match('/\bnow\s*\(|CURRENT_TIMESTAMP|statement_timestamp|transaction_timestamp|CURRENT_DATE|LOCALTIMESTAMP/i', $codigo))->toBe(0)
        ->and(substr_count($codigo, 'clock_timestamp()'))->toBe(1)
        ->and($lock)->not->toBeFalse()
        ->and($relogio)->toBeGreaterThan($lock)
        ->and($atualizacao)->toBeGreaterThan($relogio);
});
