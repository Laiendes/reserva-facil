# Evidência T008/T009 — Scaffold Laravel (diretório temporário)

**Data**: 2026-12-18

## Caminhos (relidos e revalidados pelas tarefas seguintes)

- repo=/home/santana/projetos/reserva-facil
- tmp=/tmp/tmp.7sF5vtP6le

Validações: `repo` é a raiz do Git esperada; `tmp` é absoluto, não vazio, criado por `mktemp -d` nesta sessão, diferente de `repo` e **fora** dele.

## T008 — Criação do esqueleto

Comando: `composer create-project 'laravel/laravel:^13.0' "$tmp/laravel" --no-interaction --no-scripts` (sem `--ignore-platform-reqs`; PHP 8.5.14; Composer 2.11.4). Os *scripts* pós-criação foram suprimidos: nenhum `key:generate`, SQLite ou `artisan migrate` foi executado. O diretório do repositório não foi tocado.

Versões resolvidas (do `composer.lock` do esqueleto):

| Pacote | Versão |
|---|---|
| `laravel/framework` | 13.48.0 (esqueleto exige `^13.17`; atende ao piso ≥ 13.23) |
| `laravel/pint` | 1.33.0 |
| `laravel/tinker` | 3.2.0 |
| `laravel/pail` | 1.3.0 |
| `phpunit/phpunit` | 12.5.50 (será substituído pelo PHPUnit 13 exigido pelo Pest 5, T024) |
| `nunomaduro/collision` | 8.9.6 |
| `fakerphp/faker` / `mockery/mockery` | 1.24.1 / 1.6.15 |

O esqueleto traz `"php": "^8.3"`. `laravel/sail` e `laravel/sanctum` **não** vêm no esqueleto (tratados nas T019 e T023).

## T009 — Dry-run da cópia

Comando: `rsync -avhn --ignore-existing --exclude='.git/' --exclude='.env' --exclude='vendor/' --exclude='README.md' --exclude='database/database.sqlite' "$tmp/laravel/" "$repo/"`. Saída em `scaffold-dryrun.txt`. Nada foi copiado.

### Colisões com arquivos existentes

| Arquivo | Situação |
|---|---|
| `.gitignore` | **Colide**: o `--ignore-existing` preserva o do repositório; as entradas do esqueleto serão mescladas manualmente na T012 |
| `README.md` | **Colide**: excluído pelo `--exclude`; preservado |

Nenhuma colisão com `docs/sdd/`, `specs/`, `.specify/`, `.claude/` ou `.git/`. Arquivos `.env`, `database/database.sqlite` e `vendor/` não seriam copiados.

### Pontos para decisão na T010

- `CLAUDE.md` e `AGENTS.md` (diretrizes "laravel-boost-guidelines") **seriam copiados** para a raiz. Não constam do plano nem do `tasks.md` e instruem a executar instalações/*setup*.
- Também seriam copiados arquivos de frontend que a T013 remove (`package.json`, `vite.config.js`, `.npmrc`, `resources/css`, `resources/js`, `welcome.blade.php`) e as migrations de `jobs` etc., tratadas nas T013 e T014.

## T010 — Aprovação do dry-run (2026-12-18)

Aprovado pelo responsável com a condição de excluir também `CLAUDE.md` e `AGENTS.md` do esqueleto (não copiados; suas instruções não foram seguidas). O dry-run foi regenerado com `--exclude='CLAUDE.md' --exclude='AGENTS.md'` além das exclusões anteriores. Diferença para o dry-run anterior: **apenas** a ausência dessas duas linhas. Nenhuma linha refere `README.md`, `.git/`, `.claude/`, `.specify/`, `specs/` nem `docs/`. T010 considerada aprovada.

Exclusões efetivas da cópia: `.git/`, `.env`, `vendor/`, `README.md`, `database/database.sqlite`, `CLAUDE.md`, `AGENTS.md`.

## Conferência de `composer.json` antes do `composer install` (T016)

Scripts do esqueleto: `setup` (executa `artisan migrate --force`, `npm install`, `npm run build`), `dev`, `test`, `post-autoload-dump` (`postAutoloadDump` e `artisan package:discover`), `post-update-cmd` (`vendor:publish --tag=laravel-assets`), `post-root-package-install` (copia `.env.example` para `.env`), `post-create-project-cmd` (`key:generate`, cria SQLite, `artisan migrate --graceful`) e `pre-package-uninstall`.

- `composer install` dispara apenas `post-autoload-dump` (descoberta de pacotes; sem migrations, sem frontend). `post-create-project-cmd` e `setup` **não** são acionados por `composer install`; ainda assim `setup` e `dev` serão removidos na T013, e `post-create-project-cmd` deixa de ter `migrate` e SQLite.
- Dependências do esqueleto: `require` = `php ^8.3`, `laravel/framework ^13.17`, `laravel/tinker ^3.0`; `require-dev` = `fakerphp/faker`, `laravel/pail`, `laravel/pao`, `laravel/pint`, `mockery/mockery`, `nunomaduro/collision`, `phpunit/phpunit` (este será substituído pelo Pest na T024).

## T011 — Cópia do esqueleto (2026-12-18)

`rsync -avh --ignore-existing` com as exclusões `.git/`, `.env`, `vendor/`, `README.md`, `database/database.sqlite`, `CLAUDE.md` e `AGENTS.md`, após reler e revalidar `repo` e `tmp`. `README.md`, `docs/sdd/`, `.specify/`, `.claude/`, `specs/` e `.git/` não foram alterados (`git diff` vazio sobre eles). `CLAUDE.md`/`AGENTS.md` não foram copiados. Nenhum `artisan` foi executado nesta etapa.

## T012 — `.gitignore`

Mantidas as entradas existentes. Acrescentadas as do esqueleto que faltavam (`*.log`, `.DS_Store`, `.env.backup`, `.env.production`, `.phpactor.json`, `/.codex`, `/.cursor/`, `/.nova`, `/.phpunit.cache`, `/.zed`, `/auth.json`, `/public/build`, `/public/fonts-manifest.dev.json`, `/public/hot`, `/public/storage`, `/storage/*.key`, `/storage/pail`, `_ide_helper.php`, `Homestead.*`, `Thumbs.db`) e `/storage/api-docs/`. Verificado com `git check-ignore`: `.specify/`, `.claude/skills`, `specs/` e `.env.example` **não** são ignorados; `.env` e `storage/api-docs/api-docs.json` são ignorados. Observação: a entrada preexistente `/storage/logs/` foi mantida.

## T013 — Curadoria para API sem frontend

- Removidos: `package.json`, `vite.config.js`, `.npmrc` (configuração de npm; sem frontend), `resources/` inteiro (`css/app.css`, `js/app.js`, `views/welcome.blade.php`) e `routes/web.php`.
- `bootstrap/app.php`: removida a linha `web:` do `withRouting`; mantidos `commands:` e `health: '/up'`. O `install:api` (T023) acrescentará `api:`.
- `composer.json`: removidos os *scripts* `setup` (continha `artisan migrate --force` e `npm`) e `dev`; `post-create-project-cmd` reduzido a `key:generate` (sem SQLite e sem `migrate`). Nenhum *script* restante executa `migrate` ou `npm`. `composer.lock` não foi alterado (os *scripts* não entram no `content-hash`).
- `database/database.sqlite`: inexistente (não copiado).

## T014 — Migrations fora do escopo

Estrutura real do Laravel 13.48.0: `0001_01_01_000000_create_users_table.php` contém `users`, `password_reset_tokens` e `sessions`; `0001_01_01_000001_create_cache_table.php` contém `cache` e `cache_locks`; `0001_01_01_000002_create_jobs_table.php` contém `jobs`, `job_batches` e `failed_jobs`.

- Removido o arquivo inteiro `0001_01_01_000002_create_jobs_table.php` (`jobs`, `job_batches`, `failed_jobs`).
- Removidos da migration de `users` os blocos `password_reset_tokens` e `sessions` (e seus `dropIfExists`); `users` permanece como no esqueleto (colunas ajustadas na T032).
- Mantida `0001_01_01_000001_create_cache_table.php` (`cache`, `cache_locks`).
- Nenhuma migration foi executada.

## T015 — `.env.example`

Reescrito sem segredos: `APP_NAME=ReservaFacil`, `DB_CONNECTION=pgsql`, `DB_HOST=pgsql`, `DB_PORT=5432`, `DB_DATABASE=reserva_facil`, `DB_USERNAME=sail`, `DB_PASSWORD=` (vazio), `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`, `CACHE_STORE=database`, `APP_TIMEZONE=UTC`. Removidos Redis, Memcached, AWS, Vite e SQLite. (`config/app.php` fixa `'timezone' => 'UTC'`; a variável é só documental.)

## T016 — Instalação e ambiente

- `composer validate`: válido. `composer install` pelo `composer.lock` (PHP 8.5.14, sem `--ignore-platform-reqs`): apenas o *script* `post-autoload-dump` (descoberta de pacotes) foi acionado; sem migrations, sem npm.
- `.env` criado a partir do `.env.example` (não existia) e `php artisan key:generate` executado. `.env` está ignorado pelo Git. `DB_PASSWORD` continua **vazio**: o responsável deve defini-la localmente; nenhuma credencial foi gravada, exibida ou versionada.
- Nenhum `artisan migrate` foi executado; não existe banco configurado nem arquivo SQLite.

Versões instaladas: Laravel Framework 13.48.0; `laravel/pint` 1.33.0; `laravel/tinker` 3.2.0; `laravel/pail` 1.3.0; `laravel/pao` 1.1.6; `phpunit/phpunit` 12.5.50 (substituído na T024); `nunomaduro/collision` 8.9.6; `mockery/mockery` 1.6.15; `fakerphp/faker` 1.24.1.

## Ajuste de dependência — remoção de `laravel/pao` (2026-12-18)

Autorizada pelo responsável (não consta no plano e não é necessária ao MVP). `composer why laravel/pao`: exigida apenas pelo projeto raiz (`require-dev`); nenhuma dependência aprovada a exige. Executado `composer remove --dev laravel/pao`. Diferença no `composer.lock`: removidos `laravel/pao` e sua dependência exclusiva `laravel/agent-detector`; nenhum pacote foi adicionado ou teve a versão alterada. Os scripts disparados foram só os de autoload/descoberta de pacotes e `vendor:publish --tag=laravel-assets` (sem recursos); nenhuma migration.

## T017 — Remoção do diretório temporário (2026-12-18)

Verificações antes da remoção (todas aprovadas):
- Caminho `/tmp/tmp.7sF5vtP6le`: absoluto, igual ao `realpath` (sem *symlink*), nome padrão de `mktemp -d`, dono é o usuário atual, criado nesta fase (2026-12-18 00:32), diferente de `repo` e **fora** dele.
- Conteúdo: apenas `laravel/` (esqueleto com `vendor/`). Os únicos arquivos do esqueleto ausentes no repositório são os excluídos ou removidos de forma autorizada: `CLAUDE.md`, `AGENTS.md`, `package.json`, `vite.config.js`, `.npmrc`, `resources/*`, `routes/web.php` e a migration `0001_01_01_000002_create_jobs_table.php`. Nenhum arquivo necessário ficou sem cópia.
- `composer validate`: `composer.json` válido.
- `php artisan --version`: Laravel Framework 13.48.0.
- `git status --short`: apenas arquivos do esqueleto novos, `.gitignore` e `tasks.md` modificados e as evidências; `README.md`, `docs/`, `.specify/`, `.claude/` e demais `specs/` sem alteração.

Executado `rm -rf -- "/tmp/tmp.7sF5vtP6le"` somente sobre esse caminho; confirmado que deixou de existir.

## Resumo final do scaffold (Checkpoint 2)

Versões instaladas: Laravel Framework 13.48.0; `laravel/pint` 1.33.0; `laravel/tinker` 3.2.0; `laravel/pail` 1.3.0; `phpunit/phpunit` 12.5.50 (substituído na T024); `nunomaduro/collision` 8.9.6; `mockery/mockery` 1.6.15; `fakerphp/faker` 1.24.1. PHP 8.5.14, Composer 2.11.4. Nenhuma migration foi executada.
