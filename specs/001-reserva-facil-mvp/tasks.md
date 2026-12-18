---

description: "Lista de tarefas de implementação — ReservaFácil MVP"
---

# Tasks: ReservaFácil — MVP de gestão de espaços e reservas

**Input**: `specs/001-reserva-facil-mvp/` — `plan.md`, `spec.md` (Approved), `research.md`, `data-model.md`, `contracts/openapi.yaml`, `quickstart.md`, constituição em `.specify/memory/constitution.md`.

**Prerequisites**: constituição 1.0.0, especificação e plano aprovados. Esta lista **não** autoriza implementação: o avanço de cada fase depende da aprovação do responsável (Laiendes Santana).

**Tests**: **Obrigatórios** (Constituição V e Plano): cada tarefa de implementação tem seus testes Pest em português, escritos **antes** da implementação da história (devem falhar primeiro) e executados ao final de cada fase. Há testes apenas para os CA/RN aprovados; nada fora do escopo.

**Organization**: tarefas por fase e por história (P1 → P2 → P3), respeitando dependências técnicas. As seções 1–9 solicitadas estão mapeadas abaixo.

## Format: `- [ ] T### [P?] [US?] Descrição com caminho — Aceite`

- **[P]**: marca de autoria paralela; ver a semântica exata abaixo ("Semântica de [P]").
- **[US#]**: história de usuário (US1 = US-01 … US9 = US-09).
- **Aceite**: critérios CA/RN (ou regra da constituição/plano) que a tarefa satisfaz.
- Caminhos relativos à raiz do repositório. Comandos `sail` = `./vendor/bin/sail`.
- **Citações de modelo de dados**: campos com restrição citam `data-model.md` e `tabela.campo` (ex.: `users.email`); a restrição canônica **não** é repetida aqui.
- **Rotas (F4)**: cada tarefa de rota distingue o **caminho registrado em `routes/api.php`** (sem prefixo; ex.: `register`) da **URL final** (com o prefixo `/api` aplicado pelo `bootstrap/app.php`; ex.: `/api/register`). Nunca declarar `api/...` em `routes/api.php`.
- **Rastreabilidade de RN (F15)**: na **autoria** de cada teste, identificar os CA **e** as RN que ele verifica (`->group('CA-xx.y')`/`->group('RN-xx')` ou ID no título em português), sem retrofit posterior; a T130 apenas **confere** a cobertura.
- **Convenção de nomes (F6)**: propriedades e parâmetros que recebem Repositories injetados terminam em `Repository` (ex.: `$userRepository`). A convenção só reduz falsos positivos da varredura e **não** substitui a verificação das responsabilidades de cada camada.
- **Commits e push**: nenhuma tarefa os executa; são decididos pelo responsável nos checkpoints.
- **Regra de avanço (obrigatória)**: as fases são executadas **sequencialmente**; **todos** os checkpoints (1 a 17) são revisões humanas obrigatórias e **nenhuma fase avança sem autorização expressa de Laiendes Santana**.
- **Semântica de [P]**: indica apenas que a **autoria** da tarefa pode ocorrer em paralelo com outras da mesma fase (arquivos distintos, sem dependência de Models, migrations, `BusinessClock`, Repositories ou *Resources* criados na mesma fase, sem alterar `composer.json`/`composer.lock` e sem escrever em arquivo de evidência compartilhado). **A execução de testes nunca é paralela**: todos os testes usam o mesmo banco `reserva_facil_test` e podem ser destrutivos (migração, *truncation*, `RefreshDatabase`, concorrência); execuções de teste, `composer`, `artisan` e *sail* são sempre seriais.

## Mapeamento das áreas solicitadas

| Área solicitada | Fases |
|---|---|
| 1. Preparação do ambiente e compatibilidade de versões | Fase 1 |
| 2. Scaffold preservando arquivos existentes | Fase 2 |
| 3. Infraestrutura compartilhada (PostgreSQL, Sail, Sanctum, Pest) | Fase 3 |
| 4. Nove histórias de usuário (com seus testes por critério) | Fases 4–12 (US-01, 02, 03, 06 → P1; US-04, 05, 07, 08 → P2; US-09 → P3) |
| 5. Testes dos 42 CA e das 14 RN | Testes por história nas Fases 4–12 + Fase 13 (CA-02.5, arquitetura, meta-rastreabilidade, RN) |
| 6. Concorrência real com PostgreSQL | Fase 14 |
| 7. OpenAPI e Swagger UI | Fase 15 |
| 8. CI com GitHub Actions | Fase 16 |
| 9. Validação final de conformidade | Fase 17 |

**Ordem das histórias**: US-01 → US-02 → US-03 → US-06 (P1, nessa ordem por dependência: criar reserva exige espaços e autenticação) → US-04 → US-05 → US-07 → US-08 (P2) → US-09 (P3).

---

## Fase 1: Preparação do ambiente e compatibilidade de versões

**Propósito**: Verificar o ambiente (WSL/Docker/PHP/Composer) e a compatibilidade das versões **antes** de qualquer instalação no repositório. Nenhum pacote é instalado nesta fase; consultas de metadados (`composer show -a`, `docker manifest inspect`) não instalam nada. Resultados registrados em `specs/001-reserva-facil-mvp/evidence/`. (Plano R12, R13; README §1)


- [X] T001 Verificar pré-requisitos do host no WSL (`git`, `curl`, `python3`, `docker`, `docker compose`, `docker info`, `php -v` ≥ 8.5, `composer --version` 2.x, `php -m` com `pdo_pgsql`, `pgsql`, `mbstring`, `intl`, `xml`, `curl`, `zip`) e integração WSL do Docker; registrar saídas em `specs/001-reserva-facil-mvp/evidence/environment.md`. Não usar `--ignore-platform-reqs`. Se faltar PHP 8.5/Composer, **parar** e reportar (instalação só com autorização).
- [X] T002 [P] Confirmar estado do repositório: branch `feature/reserva-facil-mvp`, árvore limpa ou apenas artefatos esperados em `specs/`, `.gitignore` atual (ignora `.env`, `.env.*`, `/vendor/`) e ausência de segredos rastreados; registrar em `specs/001-reserva-facil-mvp/evidence/repository-baseline.md`.
- [X] T003 [P] Verificar por metadados (sem instalar) que `laravel/laravel` 13.x e `laravel/framework` ≥ 13.23 declaram suporte a PHP 8.5 (`composer show -a laravel/laravel`, `composer show -a laravel/framework`); registrar versões candidatas e requisitos em `specs/001-reserva-facil-mvp/evidence/compat-laravel.md`.
- [X] T004 [P] Verificar por metadados a compatibilidade de `pestphp/pest` ^5.0 e `pestphp/pest-plugin-laravel` ^5.0 com Laravel ≥ 13.23 e PHP 8.5; registrar em `specs/001-reserva-facil-mvp/evidence/compat-pest.md`.
- [X] T005 [P] Verificar por metadados `darkaonline/l5-swagger` ^12.0 (e `swagger-php` exigido), `laravel/sanctum` (via `install:api`), `laravel/pint` e `laravel/sail` (runtime `8.5` existente); registrar em `specs/001-reserva-facil-mvp/evidence/compat-packages.md`.
- [X] T006 [P] Verificar disponibilidade da imagem `postgres:17-alpine` (`docker manifest inspect postgres:17-alpine`) e o suporte a PHP 8.5 em `shivammathur/setup-php`; anotar versões/refs candidatas das ações do GitHub (sem inventar SHAs) em `specs/001-reserva-facil-mvp/evidence/compat-ci.md`.
- [X] T007 Consolidar `specs/001-reserva-facil-mvp/evidence/compat-*.md` em `specs/001-reserva-facil-mvp/evidence/versions-summary.md` com decisão por pacote e **bloqueios** (se houver) para revisão humana.

**Checkpoint 1 (revisão humana)**: o responsável aprova o ambiente e o resumo de versões. Havendo incompatibilidade (PHP 8.5, Pest 5, L5-Swagger 12), **parar** e decidir antes da Fase 2. **Obrigatório: a fase seguinte só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 2: Scaffold do Laravel preservando arquivos existentes

**Propósito**: Criar o esqueleto Laravel 13 **fora** do repositório e copiá-lo sem sobrescrever documentação, `.specify/`, `.claude/`, `specs/` e `.git/`. Sem frontend. (Plano R12; README §3)


- [X] T008 Inicializar e **validar** as variáveis de caminho e criar o esqueleto fora do repositório: `repo="$(git rev-parse --show-toplevel)"` (deve ser `/home/santana/projetos/reserva-facil`); `tmp="$(mktemp -d)"` (validar: não vazio, caminho absoluto, **fora** de `$repo`, diferente de `$repo`); persistir `repo` e `tmp` em `specs/001-reserva-facil-mvp/evidence/scaffold-log.md` (o estado do shell não persiste entre comandos; as tarefas seguintes **releem** esses valores e revalidam). Criar com `composer create-project 'laravel/laravel:^13.0' "$tmp/laravel" --no-interaction --no-scripts` — o `--no-scripts` **impede** os *scripts* pós-criação do esqueleto (`key:generate`, criação do SQLite e **`php artisan migrate`**) e, portanto, qualquer migration automática contra bancos não autorizados. Registrar versão instalada.
- [X] T009 Reler `repo` e `tmp` de `specs/001-reserva-facil-mvp/evidence/scaffold-log.md` e revalidar os caminhos; gerar a lista de cópia em *dry-run*: `rsync -avhn --ignore-existing --exclude='.git/' --exclude='.env' --exclude='vendor/' --exclude='README.md' --exclude='database/database.sqlite' "$tmp/laravel/" "$repo/"`; salvar a saída em `specs/001-reserva-facil-mvp/evidence/scaffold-dryrun.txt` e destacar colisões (em especial `.gitignore`).
- [X] T010 **Revisão humana da lista do dry-run** (`specs/001-reserva-facil-mvp/evidence/scaffold-dryrun.txt`): apresentar o resultado ao responsável e **aguardar aprovação** antes de copiar. Nada é copiado sem aprovação.
- [X] T011 Após a aprovação da T010, reler/revalidar `repo` e `tmp` e copiar com `rsync -avh --ignore-existing` (mesmas exclusões, sem `n`); conferir com `git status --short` que `README.md`, `docs/sdd/`, `.specify/`, `.claude/`, `specs/` e `.git/` não foram sobrescritos. **Nenhum** comando `artisan` é executado nesta fase (o `vendor/` só existe após a T016).
- [X] T012 Mesclar manualmente as entradas do `.gitignore` do esqueleto que faltam no existente (ex.: `/public/build`, `/public/hot`, `/public/storage`, `/storage/*.key`, `.env.backup`, `.env.production`, `auth.json`, `Homestead.*`), **mantendo** as entradas atuais (`.env`, `.env.*`, `!.env.example`, `/vendor/`, `.claude/settings.local.json`, etc.) e sem ignorar `.specify/` nem `.claude/skills`; **incluir `/storage/api-docs/`** (documentação gerada, recriada localmente e na CI; o contrato aprovado permanece versionado em `specs/001-reserva-facil-mvp/contracts/openapi.yaml`); arquivo: `.gitignore`.
- [X] T013 Curar o esqueleto para API sem frontend: remover/não manter `package.json`, `vite.config.js`, `resources/js/`, `resources/css/`, a view `resources/views/welcome.blade.php` e as rotas web de boas-vindas em `routes/web.php`; remover `database/database.sqlite` se copiado; ajustar `composer.json` removendo/adaptando *scripts* que dependem de `npm`/Vite (`setup`, `dev`) e qualquer *script* que execute `artisan migrate`; manter apenas o necessário para o *health check* `/up` (rota auxiliar do framework). Arquivos: `package.json`, `vite.config.js`, `resources/`, `routes/web.php`, `bootstrap/app.php`, `composer.json`.
- [X] T014 Inspecionar a **estrutura real** das migrations do Laravel instalado (a distribuição varia por versão: `sessions` e `password_reset_tokens` costumam estar **dentro** da migration de `users`; `jobs`, `job_batches` e `failed_jobs` em arquivo próprio) e remover as tabelas fora do escopo — `sessions`, `password_reset_tokens`, `jobs`, `job_batches`, `failed_jobs` — apagando o arquivo inteiro quando for exclusivo delas ou apenas o bloco correspondente quando estiverem embutidas em outra migration; manter `cache` e `cache_locks` (limitador de login); a migration de `users` é ajustada na T032. Registrar em `specs/001-reserva-facil-mvp/evidence/scaffold-log.md` o que foi removido. Arquivos: `database/migrations/*`.
- [X] T015 Ajustar `.env.example` (sem segredos; **antes** de criar o `.env`): `APP_NAME=ReservaFacil`, `DB_CONNECTION=pgsql`, `DB_HOST=pgsql`, `DB_PORT=5432`, `DB_DATABASE=reserva_facil`, `DB_USERNAME=sail`, `DB_PASSWORD=` (vazio, para o desenvolvedor preencher localmente), `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`, `CACHE_STORE=database`, `APP_TIMEZONE=UTC`; sem Redis; sem referência a SQLite. Arquivo: `.env.example`.
- [X] T016 Executar `composer install` (PHP 8.5 do WSL, respeitando `composer.lock`), criar `.env` a partir do `.env.example` já ajustado **somente se não existir**, e `php artisan key:generate`. O **responsável** define localmente a senha em `.env` (`DB_PASSWORD`; nunca no chat, no Git ou em `.env.example`). **Não** executar `artisan migrate` aqui (as migrations só rodam na Fase 3, após a guarda do banco). `.env` **não** é versionado; registrar versões instaladas em `specs/001-reserva-facil-mvp/evidence/scaffold-log.md`.
- [X] T017 **Requer autorização humana.** Antes de remover o diretório temporário: reler `tmp` de `specs/001-reserva-facil-mvp/evidence/scaffold-log.md`, revalidar (não vazio, absoluto, `mktemp` criado nesta sessão, **fora** do repositório, diferente de `$repo`), listar seu conteúdo ao responsável e confirmar a integridade da base (`php artisan --version`, `git status --short`); somente com a autorização expressa executar `rm -rf -- "$tmp"` apenas sobre esse caminho. Sem autorização, **manter** o diretório e registrar o caminho.

**Checkpoint 2 (revisão humana)**: o responsável revisa `git status --short` e o diff do scaffold (documentação e Spec Kit intactos, sem frontend, `.gitignore` íntegro) e, se desejar, realiza o commit do scaffold (**o commit é feito pelo responsável**). **Obrigatório: a fase seguinte só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 3: Infraestrutura compartilhada (PostgreSQL, Sail, Sanctum, Pest, base do domínio)

**Propósito**: Pré-requisitos bloqueantes para todas as histórias: Sail com PostgreSQL 17, banco de testes isolado, Sanctum, Pest, Pint, L5-Swagger instalado, base de domínio (enums, migrations, models, factories, relógio de negócio, formato de erro, middleware). (Plano R1, R3, R6, R8, R9, R12; data-model.md)


- [X] T018 Instalar Sail e gerar o Compose: `composer require laravel/sail --dev` e `php artisan sail:install --with=pgsql` (somente `pgsql`; sem Redis/Mailpit/etc.). Arquivos: `composer.json`, `composer.lock`, `compose.yaml`.
- [X] T019 Ajustar `compose.yaml` e conferir a **compatibilidade com o `.env`**: runtime `vendor/laravel/sail/runtimes/8.5`; serviço `pgsql` com imagem `postgres:17-alpine` (tag fixada, sem `latest`) e `POSTGRES_DB`/`POSTGRES_USER`/`POSTGRES_PASSWORD` lidos de `DB_DATABASE`/`DB_USERNAME`/`DB_PASSWORD` do `.env` **local não versionado**; montar `docker/pgsql/create-test-database.sql` em `/docker-entrypoint-initdb.d/`; volume nomeado; portas ajustáveis por `APP_PORT`/`FORWARD_DB_PORT`. Nenhuma senha em `compose.yaml`. Arquivo: `compose.yaml`.
- [X] T020 [P] Criar o script de inicialização que cria o banco `reserva_facil_test` (sem tocar em `reserva_facil`). Arquivo: `docker/pgsql/create-test-database.sql`.
- [X] T021 O responsável confirma a senha local no `.env`; subir o ambiente (`./vendor/bin/sail up -d`) e verificar `sail ps` (pgsql *healthy*), `sail php -v` (8.5.x), `sail artisan --version` (13.x) e que usuário, banco e senha do `.env` **coincidem** com os do serviço `pgsql` (conexão `psql` bem-sucedida); registrar em `specs/001-reserva-facil-mvp/evidence/sail-verification.md`. **Não** apagar volumes e **não** rodar migrations.
- [X] T022 Garantir o banco `reserva_facil_test`: se o volume já existia, executar uma única vez `docker compose exec pgsql psql -U sail -d postgres -c 'CREATE DATABASE reserva_facil_test;'`; confirmar por `\l`, que o mesmo usuário/senha local acessam o banco e que `CREATE EXTENSION IF NOT EXISTS btree_gist` é permitido; registrar em `specs/001-reserva-facil-mvp/evidence/sail-verification.md`.
- [X] T023 Instalar a infraestrutura de API/Sanctum: `./vendor/bin/sail artisan install:api` (aceitar **somente** Sanctum; **recusar** a execução automática das migrations, caso o comando a ofereça — as migrations só rodam na T037, após os ajustes das T032–T034; se alguma for executada por engano, **parar** e comunicar o responsável, sem `migrate:fresh`); conferir `routes/api.php`, `config/sanctum.php`, migration de `personal_access_tokens`. Arquivos: `routes/api.php`, `config/sanctum.php`, `bootstrap/app.php`, `database/migrations/*personal_access_tokens*`.
- [X] T024 Instalar Pest 5: remover `phpunit/phpunit` direto, `composer require --dev 'pestphp/pest:^5.0' 'pestphp/pest-plugin-laravel:^5.0' --with-all-dependencies`, `sail pest --init`; remover os testes de exemplo do esqueleto. Sem desabilitar verificação de plataforma. Arquivos: `composer.json`, `composer.lock`, `tests/Pest.php`, `tests/Feature/ExampleTest.php`, `tests/Unit/ExampleTest.php`.
- [X] T025 Verificar o Pint do esqueleto (`composer show laravel/pint`; instalar apenas se ausente), criar `pint.json` com o preset `laravel` e executar `sail pint --test` como linha de base. Arquivos: `pint.json`, `composer.json`.
- [X] T026 Instalar L5-Swagger: `sail composer require 'darkaonline/l5-swagger:^12.0'` e `sail artisan vendor:publish --provider="L5Swagger\L5SwaggerServiceProvider"`; **não** gerar documentação ainda. Arquivos: `composer.json`, `composer.lock`, `config/l5-swagger.php`.
- [X] T027 Configurar o ambiente de teste: `phpunit.xml` com `APP_ENV=testing`, `DB_CONNECTION=pgsql`, `DB_DATABASE=reserva_facil_test` (*force*), `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`, sem SQLite e **sem credenciais**; host/porta/usuário/senha vêm de `.env.testing` **local não versionado** (host `pgsql` no Sail; mesmos usuário/senha do `.env`) ou de variáveis do ambiente (na CI, as do serviço PostgreSQL). Arquivo: `phpunit.xml`.
- [X] T028 Criar a **guarda do banco de testes**, executada **antes de qualquer migração, truncation ou operação destrutiva**: (0) **antes de depender dos nomes dos *hooks***, verificar no Laravel e no Pest instalados que `beforeRefreshingDatabase()` e `beforeTruncatingDatabase()` existem e quando disparam (leitura do código em `vendor/`); se algum não existir ou disparar tarde demais, usar o **mecanismo equivalente** que execute a guarda antes de qualquer operação destrutiva e registrar a escolha em `specs/001-reserva-facil-mvp/evidence/phase3.md`; (a) no `createApplication`/`setUp`, falha se o nome configurado da conexão não for **exatamente** `reserva_facil_test`; (b) nos *hooks* `beforeRefreshingDatabase()` e `beforeTruncatingDatabase()` (e antes de qualquer `migrate`/`truncate` da concorrência), consulta `SELECT current_database()` e **falha** se não for exatamente `reserva_facil_test` (não basta o sufixo `_test`). Configurar `tests/Pest.php` (TestCase, `RefreshDatabase` nas suítes Feature/Unit comuns, grupo `concurrency` sem transação). Arquivos: `tests/TestCase.php`, `tests/Pest.php`. Aceite: Plano R9, Constituição V.
- [X] T029 Testes Pest em português da guarda: aceita exatamente `reserva_facil_test`; **reprova** outros nomes (`reserva_facil`, `reserva_facil_test2`, `x_test`) por unidade que recebe o nome; e comprova que a guarda roda **antes** do `RefreshDatabase` (o *hook* ou o mecanismo equivalente verificado na T028 falha sem tocar no banco). Arquivo: `tests/Feature/Infra/BancoDeTestesTest.php`. Aceite: Constituição V.
- [X] T030 Criar `config/reservafacil.php` (fuso de negócio `America/Fortaleza`, paginação padrão 15 e máximo 100, limite de login 5/min) e definir `app.timezone` = `UTC` via `APP_TIMEZONE`. Arquivos: `config/reservafacil.php`, `config/app.php`. Aceite: RN-11, RN-03.
- [X] T031 [P] Criar os Enums com sufixo `Enum`: `UserRoleEnum` (`user`, `admin`) e `ReservationStatusEnum` (`confirmed`, `cancelled`). Arquivos: `app/Enums/UserRoleEnum.php`, `app/Enums/ReservationStatusEnum.php`.
- [X] T032 Ajustar a migration de usuários conforme `data-model.md` — `users.name`, `users.email` (único, `CHECK email = lower(email)`), `users.password`, `users.role` (`CHECK` em `user`/`admin`, padrão `user`); remover `email_verified_at` e `remember_token`, e remover do mesmo arquivo as tabelas `sessions` e `password_reset_tokens`, se estiverem embutidas nele (ver T014). Arquivo: `database/migrations/0001_01_01_000000_create_users_table.php`. Aceite: CA-01.2, CA-01.3, RN-13.
- [X] T033 Criar a migration de espaços conforme `data-model.md` — `spaces.name`, `spaces.description`, `spaces.capacity` (`CHECK > 0`), `spaces.opening_time`, `spaces.closing_time` (`CHECK opening_time < closing_time`), `spaces.is_active` (padrão `true`). Arquivo: `database/migrations/2026_12_18_000001_create_spaces_table.php`. Aceite: CA-03.1, CA-03.2.
- [X] T034 Criar a migration de reservas conforme `data-model.md` — `reservations.space_id`, `reservations.user_id` (FK `RESTRICT`), `reservations.starts_at`, `reservations.ends_at` (`CHECK ends_at > starts_at`), `reservations.status` (`CHECK`), `reservations.cancelled_at` (`CHECK` de coerência com `status`); `CREATE EXTENSION IF NOT EXISTS btree_gist`; restrição `EXCLUDE USING gist (space_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&) WHERE (status = 'confirmed')` e índices `(user_id, starts_at DESC, id DESC)`, `(space_id, starts_at)`, `(status, starts_at)` por SQL bruto **somente na migration**. Arquivo: `database/migrations/2026_12_18_000002_create_reservations_table.php`. Aceite: RN-06, RN-07, RN-09, RN-10.
- [X] T035 Criar os Models: `User` (com `HasApiTokens`, cast de `role` para `UserRoleEnum`, senha com cast `hashed`), `Space` (cast de `is_active`, horários como texto `H:i`), `Reservation` (casts de `starts_at`/`ends_at`/`cancelled_at` e `status`) com relações `hasMany`/`belongsTo` e **sem** consultas de negócio. Arquivos: `app/Models/User.php`, `app/Models/Space.php`, `app/Models/Reservation.php`.
- [X] T036 Criar *factories* para `User` (padrão `user`; estado `admin`), `Space` (08:00–18:00, ativo; estados `inactive`) e `Reservation` (confirmada; estados `cancelled`, `past`, `ongoing`, `future` com margens ≥ 30 min), usadas apenas em testes. Arquivos: `database/factories/UserFactory.php`, `database/factories/SpaceFactory.php`, `database/factories/ReservationFactory.php`.
- [X] T037 Executar `sail artisan migrate` apenas no banco de **desenvolvimento** `reserva_facil` (conferir antes o `DB_DATABASE` efetivo; nunca `migrate:fresh`) e verificar via `psql` (`\d reservations`) as restrições, o `EXCLUDE` e os índices; registrar em `specs/001-reserva-facil-mvp/evidence/schema-verification.md`. O banco `reserva_facil_test` só é migrado pela suíte, **depois** da guarda (T029 aprovada); nenhuma migration automática contra banco não autorizado.
- [X] T038 Criar `BusinessClock` (sem acesso a dados): `now()`, conversão para America/Fortaleza, limites do dia local, `ceilToMinute`, dia local de um instante, hora local; mockável com `Carbon::setTestNow`. Arquivo: `app/Support/BusinessClock.php`. Aceite: RN-03, RN-05, RN-11, CA-05.1.
- [X] T039 Testes Unit em português do `BusinessClock`: 10:15:30 → 10:16:00; 10:15:00 permanece; normalização de offsets (ex.: `13:00Z` = 10:00 local); dia local na virada de UTC; limites do dia. Arquivo: `tests/Unit/BusinessClockTest.php`. Aceite: RN-03, RN-11, CA-05.1.
- [X] T040 Criar a base de exceções de domínio e o formato de erro único `{message, code, errors?}`: classe base `DomainException` (status, code) em `app/Exceptions/Domain/` e renderização em `bootstrap/app.php` para 401, 403, 404, 409, 422, 429 em rotas `api/*`, **sem** stack trace nem dados sensíveis (também com `APP_DEBUG=true`). Arquivos: `app/Exceptions/Domain/DomainException.php`, `bootstrap/app.php`. Aceite: Constituição IV.
- [X] T041 Teste Feature em português do formato de erro **compatível com a Fase 3**, usando **rotas exclusivas de teste registradas dentro do próprio teste** (não em `routes/api.php`): 401 (`auth:sanctum`), 403 (`abort(403)`), 404 (rota inexistente), 422 (validação inline com `errors`), 429 (`throttle:1,1`), conflito de domínio (rota que lança uma subclasse de `DomainException` definida no teste) e erro inesperado → 500 genérico; corpo `{message, code}` (e `errors` apenas em 422), sem `trace`/`exception`, também com `APP_DEBUG=true`. As formas de erro específicas de cada funcionalidade (por exemplo 403 do middleware `admin`, 409 `reservation_conflict`) são verificadas **nos testes das histórias**. Arquivo: `tests/Feature/Infra/FormatoDeErroTest.php`. Aceite: Constituição IV.
- [X] T042 Criar o middleware `EnsureUserIsAdmin` (403 com `code=forbidden`) e registrar o alias `admin` em `bootstrap/app.php`. Arquivos: `app/Http/Middleware/EnsureUserIsAdmin.php`, `bootstrap/app.php`. Aceite: RN-12.
- [X] T043 Preparar `routes/api.php` **sem** o prefixo `api` nas definições (o `bootstrap/app.php` já aplica `/api`, evitando `/api/api/...`), com o esqueleto de grupos (públicas, `auth:sanctum`, `admin`) e `whereNumber` nos parâmetros; sem *route-model binding* implícito; **remover as rotas de exemplo** do esqueleto/`install:api` (por exemplo `GET /user`). Rotas auxiliares do framework (`/up`; rotas de Sanctum e do L5-Swagger quando existirem) não contam como operações de negócio e serão listadas à parte. Arquivo: `routes/api.php`.

**Checkpoint 3 (revisão humana)**: ambiente Sail operante, banco de testes isolado e guardado, migrations aplicadas com `EXCLUDE`/`CHECK` verificados, `sail pest` executando (suíte de fundação verde), `sail pint --test` verde. Revisar o diff (sem segredos). O commit é feito pelo responsável. **Obrigatório: a fase seguinte só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 4: User Story 1 — Cadastrar conta comum (Prioridade: P1) 🎯 MVP

**Propósito**: **Objetivo**: visitante cria conta comum. **Teste independente**: cadastro válido cria conta com perfil `user`; cadastros inválidos não criam conta; `role`/`is_admin` presentes (inclusive `null`) são rejeitados. **Critérios**: CA-01.1 a CA-01.4; RN-13.


- [X] T044 [P] [US1] Testes Feature em português (um por critério, com *datasets*): CA-01.1 cadastro válido cria conta comum e normaliza e-mail; CA-01.2 sem nome/e-mail, e-mail inválido, duplicado, duplicado com maiúsculas, senha < 8, sem confirmação (nenhuma conta criada); CA-01.3 chaves `role` e `is_admin` presentes com `"admin"`, `true`, `null`, `""`, `0` → 422 sem conta; CA-01.4 resposta sem senha/hash e senha armazenada com hash. Arquivo: `tests/Feature/Auth/CadastroTest.php`. Aceite: CA-01.1–CA-01.4, RN-13.
- [X] T045 [US1] Criar `UserRepository` com `emailExists`, `create` (perfil `UserRoleEnum::User` por padrão) e tradução da violação de unicidade do banco em erro de validação 422. Arquivo: `app/Repositories/UserRepository.php`. Cita `users.email`, `users.role` (data-model.md). Aceite: CA-01.1, CA-01.2.
- [X] T046 [US1] Criar `EmailNotTakenRule` que valida a unicidade do e-mail **via `UserRepository`** (sem query ad hoc). Arquivo: `app/Rules/EmailNotTakenRule.php`. Cita `users.email` (data-model.md). Aceite: CA-01.2.
- [X] T047 [US1] Criar `RegisterRequest`: `name`, `email` (minúsculas em `prepareForValidation`, formato, `EmailNotTakenRule`), `password` (`min:8`, `confirmed`, sem regras de complexidade) e **`role`/`is_admin` com a regra `missing`** (rejeita a presença da chave mesmo com `null`/vazio; fallback `array_key_exists` em `after()` se algum caso do dataset escapar). Arquivo: `app/Http/Requests/RegisterRequest.php`. Cita `users.name`, `users.email`, `users.password`, `users.role` (data-model.md). Aceite: CA-01.2, CA-01.3, RN-13.
- [X] T048 [P] [US1] Criar `UserResource` (`id`, `name`, `email`, `role`; nunca senha/hash/token). Arquivo: `app/Http/Resources/UserResource.php`. Aceite: CA-01.4.
- [X] T049 [US1] Criar `UserService::register` (cria conta comum via `UserRepository`; sem queries). Arquivo: `app/Services/UserService.php`. Aceite: CA-01.1, CA-01.3.
- [X] T050 [US1] Criar `AuthController::register` (fino: `RegisterRequest` → `UserService` → `UserResource`, 201) e a rota pública registrada como `POST register` (URL final `POST /api/register`). Arquivos: `app/Http/Controllers/Api/AuthController.php`, `routes/api.php`. Aceite: CA-01.1.
- [X] T051 [US1] Executar `sail pest tests/Feature/Auth/CadastroTest.php` e `sail pint --test`; registrar o resultado em `specs/001-reserva-facil-mvp/evidence/us1.md`.

**Checkpoint 4 (revisão humana obrigatória)**: US-01 verificada de forma independente (CA-01.1–01.4 verdes). **Obrigatório: a Fase 5 só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 5: User Story 2 — Acessar e encerrar a sessão (Prioridade: P1)

**Propósito**: **Objetivo**: login, identificação e logout com Bearer token. **Teste independente**: login válido autentica em `/me`; logout invalida só o token usado. **Critérios**: CA-02.1 a CA-02.4 (CA-02.5 cobre todas as rotas e é verificado na Fase 13); RN-01. **Depende de**: Fase 4 (`UserRepository`, `AuthController`).


- [X] T052 [P] [US2] Testes Feature em português: CA-02.1 login correto devolve token que autentica em `/me`; CA-02.2 senha incorreta e e-mail inexistente → mesma 401 e mesma mensagem; excesso de tentativas → 429. Arquivo: `tests/Feature/Auth/LoginTest.php`. Aceite: CA-02.1, CA-02.2.
- [X] T053 [P] [US2] Testes Feature em português: CA-02.3 `/me` devolve apenas dados não sensíveis. Arquivo: `tests/Feature/Auth/IdentificacaoTest.php`. Aceite: CA-02.3.
- [X] T054 [P] [US2] Testes Feature em português: CA-02.4 logout → 204; o mesmo token passa a 401; outro token do mesmo usuário continua válido. Arquivo: `tests/Feature/Auth/LogoutTest.php`. Aceite: CA-02.4.
- [X] T055 [P] [US2] Criar `LoginRequest` (`email`, `password` obrigatórios). Arquivo: `app/Http/Requests/LoginRequest.php`. Aceite: CA-02.1.
- [X] T056 [US2] Estender `UserRepository` com `findByEmail`, `issueToken(User, string $name): string` e `revokeCurrentToken(User): void` (**emissão/revogação de tokens são persistência acionada pela aplicação e ficam no Repository**; a resolução do token pelo guard é do framework). Arquivo: `app/Repositories/UserRepository.php`. Aceite: CA-02.1, CA-02.4.
- [X] T057 [US2] Criar `AuthService` (`login`: valida credencial e pede o token ao Repository, falha genérica sem revelar existência da conta; `logout`: pede a revogação ao Repository) — sem `createToken`/`currentAccessToken()` no Service. Arquivo: `app/Services/AuthService.php`. Aceite: CA-02.1, CA-02.2, CA-02.4.
- [X] T058 [P] [US2] Criar a exceção de domínio `InvalidCredentialsException` (401, `code=invalid_credentials`, mensagem genérica). Arquivo: `app/Exceptions/Domain/InvalidCredentialsException.php`. Aceite: CA-02.2.
- [X] T059 [P] [US2] Criar `LoginResource` (`token`, `token_type=Bearer`, `user`). Arquivo: `app/Http/Resources/LoginResource.php`. Aceite: CA-02.1.
- [X] T060 [US2] Registrar o limitador `login` (5 tentativas/min por e-mail+IP, 429 com `code=too_many_attempts`). Arquivo: `app/Providers/AppServiceProvider.php`. Aceite: CA-02.2.
- [X] T061 [US2] Estender `AuthController` com `login`, `me`, `logout` (finos) e as rotas registradas `POST login` (`throttle:login`), `GET me`, `POST logout` (`auth:sanctum`) — URLs finais `POST /api/login`, `GET /api/me`, `POST /api/logout`. Arquivos: `app/Http/Controllers/Api/AuthController.php`, `routes/api.php`. Aceite: CA-02.1–CA-02.4.
- [X] T062 [US2] Executar os testes da US-02 e `sail pint --test`; registrar em `specs/001-reserva-facil-mvp/evidence/us2.md`.

**Checkpoint 5 (revisão humana obrigatória)**: US-02 verificada (CA-02.1–02.4 verdes; token emitido/revogado somente pelo Repository). **Obrigatório: a Fase 6 só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 6: User Story 3 — Gerenciar espaços (Prioridade: P1)

**Propósito**: **Objetivo**: administrador cadastra, edita, ativa e desativa espaços (sem exclusão definitiva). **Teste independente**: admin cria/edita/desativa; usuário comum recebe 403; mudança de horário que deixaria reserva fora do funcionamento é rejeitada. **Critérios**: CA-03.1 a CA-03.6; RN-02, RN-05, RN-12. **Depende de**: Fases 3 e 5. A parte de CA-03.5 que exige criar reservas por endpoint é verificada na Fase 7.


- [X] T063 [P] [US3] Teste em português do comando de provisionamento do administrador (senha por prompt oculto simulado, sem senha em argumento; recusa e-mail já existente sem promover usuário; mesmas regras de senha): `tests/Feature/Console/CriarAdministradorTest.php`. Aceite: Constituição III, RN-12, RN-13 (provisionamento local seguro).
- [X] T064 [US3] Criar `UserService::createAdmin` (via `UserRepository`) e o comando `reservafacil:create-admin {email} {--name=}` (senha por prompt oculto ou `ADMIN_PASSWORD` em modo não interativo; sem seeder com credenciais; não promove usuário existente). Arquivos: `app/Services/UserService.php`, `app/Console/Commands/CreateAdminCommand.php`. Aceite: Constituição III, RN-12, RN-13.
- [X] T065 [P] [US3] Testes Feature em português: CA-03.1 admin cria espaço (descrição opcional; nasce ativo); CA-03.2 nome ausente, capacidade 0/negativa/decimal/texto, abertura ≥ fechamento, horário malformado (nenhuma linha criada); CA-03.4 usuário comum em `POST` → 403 e sem token → 401. Arquivo: `tests/Feature/Spaces/CadastroDeEspacoTest.php`. Aceite: CA-03.1, CA-03.2, CA-03.4, RN-12.
- [X] T066 [P] [US3] Testes Feature em português: CA-03.3 admin edita dados, desativa e reativa; espaço inexistente → 404; CA-03.4 usuário comum em `PATCH` → 403. Arquivo: `tests/Feature/Spaces/EdicaoDeEspacoTest.php`. Aceite: CA-03.3, CA-03.4, RN-12.
- [X] T067 [P] [US3] Testes Feature em português (reservas criadas por *factory*, **sem** usar endpoints de reserva): CA-03.5 após `PATCH is_active=false`, **verificar no banco** que as reservas confirmadas e canceladas permanecem inalteradas (mesmo status, `starts_at`/`ends_at`, `cancelled_at`) e que nenhuma foi apagada; CA-03.6 capacidade/descrição não alteram reservas anteriores. A **consulta do histórico pelo endpoint** é verificada na Fase 10 (T103). Arquivo: `tests/Feature/Spaces/DesativacaoPreservaReservasTest.php`. Aceite: CA-03.5, CA-03.6, RN-02.
- [X] T068 [P] [US3] Testes Feature em português: CA-03.6 rejeita (409 `space_hours_conflict`, horário anterior mantido) fechar antes do fim de reserva **futura**, abrir depois do início, e alterar com reserva **em andamento**; aceita quando só há reservas encerradas ou canceladas fora do novo horário. Arquivo: `tests/Feature/Spaces/AlteracaoDeHorarioTest.php`. Aceite: CA-03.6, RN-05.
- [X] T069 [P] [US3] Criar `StoreSpaceRequest` (`name`, `description` opcional, `capacity` inteiro ≥ 1, `opening_time`/`closing_time` `H:i` com abertura < fechamento). Arquivo: `app/Http/Requests/StoreSpaceRequest.php`. Cita `spaces.name`, `spaces.description`, `spaces.capacity`, `spaces.opening_time`, `spaces.closing_time` (data-model.md). Aceite: CA-03.1, CA-03.2.
- [X] T070 [P] [US3] Criar `UpdateSpaceRequest` (atualização parcial; `is_active` booleano; mesmas regras de formato). Arquivo: `app/Http/Requests/UpdateSpaceRequest.php`. Cita `spaces.capacity`, `spaces.opening_time`, `spaces.closing_time`, `spaces.is_active` (data-model.md). Aceite: CA-03.3.
- [X] T071 [P] [US3] Criar as exceções de domínio `SpaceNotFoundException` (404, `not_found`) e `SpaceHoursConflictException` (409, `space_hours_conflict`). Arquivos: `app/Exceptions/Domain/SpaceNotFoundException.php`, `app/Exceptions/Domain/SpaceHoursConflictException.php`. Aceite: CA-03.3, CA-03.6.
- [X] T072 [US3] Criar `SpaceRepository` com `create`, `findById` e `updateUnderLock(spaceId, changes, guard)` (transação + `FOR UPDATE` da linha do espaço + *guard* do Service + persistência). Arquivo: `app/Repositories/SpaceRepository.php`. Cita `spaces.is_active`, `spaces.opening_time`, `spaces.closing_time` (data-model.md). Aceite: CA-03.1, CA-03.3, CA-03.5, CA-03.6.
- [X] T073 [US3] Criar `ReservationRepository` com `existsConfirmedOutsideHours(spaceId, opening, closing, now)` (reservas confirmadas com `ends_at > agora` fora do novo horário, avaliando hora local em America/Fortaleza). Arquivo: `app/Repositories/ReservationRepository.php`. Cita `reservations.starts_at`, `reservations.ends_at`, `reservations.status` (data-model.md). Aceite: CA-03.6.
- [X] T074 [US3] Criar `SpaceService` com `create` e `update` (mescla valores, valida abertura < fechamento, *guard* que usa `ReservationRepository` e `BusinessClock` **após** o lock; desativar apenas altera `is_active` e preserva reservas). Arquivo: `app/Services/SpaceService.php`. Aceite: CA-03.1–CA-03.6, RN-02, RN-05.
- [X] T075 [P] [US3] Criar `SpaceResource` (`id`, `name`, `description`, `capacity`, `opening_time`, `closing_time`, `is_active`; sem dados de reservas). Arquivo: `app/Http/Resources/SpaceResource.php`. Aceite: CA-04.3.
- [X] T076 [US3] Criar `SpaceController::store` e `update` (finos) e as rotas registradas `POST spaces` e `PATCH spaces/{space}` (URLs finais `POST /api/spaces` e `PATCH /api/spaces/{space}`) sob `auth:sanctum` + `admin`. Arquivos: `app/Http/Controllers/Api/SpaceController.php`, `routes/api.php`. Aceite: CA-03.1–CA-03.4.
- [X] T077 [US3] Executar os testes da US-03 e `sail pint --test`; registrar em `specs/001-reserva-facil-mvp/evidence/us3.md`.

**Checkpoint 6 (revisão humana)**: fluxo P1 parcial verificado (cadastro → login → administrador provisionado → gestão de espaços). Conferir que nenhum Service contém consultas e que o administrador não é criável por HTTP. **Obrigatório: a fase seguinte só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 7: User Story 6 — Criar reserva (Prioridade: P1)

**Propósito**: **Objetivo**: usuário autenticado reserva um espaço sem sobreposição. **Teste independente**: reserva válida (201), conflito (409), adjacência (201), validações (422), espaço inativo (409), responsável sempre o autenticado. **Critérios**: CA-06.1 a CA-06.5 e CA-06.7 (CA-06.6 na Fase 14); CA-03.5 (nova reserva em espaço inativo); RN-01 a RN-06, RN-11, RN-13. **Depende de**: Fases 5 e 6.


- [X] T078 [P] [US6] Testes Feature em português: CA-06.1 cria reserva confirmada vinculada ao autenticado; CA-06.2 `space_id` inexistente → 422 e espaço inativo → 409 (`space_inactive`); CA-03.5 após desativar, nova reserva → 409 e, reativado, volta a permitir; RN-01 sem token → 401. Arquivo: `tests/Feature/Reservations/CriacaoDeReservaTest.php`. Aceite: CA-06.1, CA-06.2, CA-03.5, RN-01, RN-02.
- [X] T079 [P] [US6] Testes Feature em português (*datasets*): CA-06.3 início passado (relógio real), fim = início, fim < início, dias locais diferentes, 07:59–09:00, 17:00–18:01, segundos ≠ 0, offset ausente, offsets diferentes de -03:00 normalizados (inclusive virada de dia em UTC); nenhuma reserva criada. Arquivo: `tests/Feature/Reservations/ValidacaoDeReservaTest.php`. Aceite: CA-06.3, RN-03, RN-04, RN-05, RN-11.
- [X] T080 [P] [US6] Testes Feature em português (*dataset* com **uma linha por solicitação** dos casos de borda — espaço 08:00–18:00, reserva 10:00–11:00 criada por *factory*): 09:00–10:00 permitida; 09:30–10:30, 10:00–11:00, 10:15–10:45, 10:30–11:30, 09:00–12:00 conflito; 11:00–12:00, 08:00–09:00, 17:00–18:00 permitidas; 07:59–09:00, 17:00–18:01, 12:00–12:00, 13:00–12:00 e 17:00–08:00 do dia seguinte rejeitadas; outro espaço permitida; CA-06.5 várias adjacentes; e "após cancelar a existente" usando **reserva em estado `cancelled` criada por *factory*** — **sem** depender do endpoint de cancelamento (Fase 11); o cenário de ponta a ponta com o endpoint é verificado em T110 (CA-08.2). Arquivo: `tests/Feature/Reservations/ConflitoDeReservaTest.php`. Aceite: CA-06.4, CA-06.5, RN-06, RN-07.
- [X] T081 [P] [US6] Testes Feature em português: CA-06.7 chave `user_id` presente (valor, `null`, `""`) → 422; o responsável é sempre o autenticado. Arquivo: `tests/Feature/Reservations/ResponsavelDaReservaTest.php`. Aceite: CA-06.7, RN-13.
- [X] T082 [P] [US6] Criar `StoreReservationRequest`: `space_id` inteiro, `starts_at`/`ends_at` ISO 8601 **com offset explícito** e segundos = 0, e `user_id` com a regra `missing` (rejeita presença mesmo com `null`). Arquivo: `app/Http/Requests/StoreReservationRequest.php`. Cita `reservations.space_id`, `reservations.starts_at`, `reservations.ends_at` (data-model.md). Aceite: CA-06.3, CA-06.7, RN-13.
- [X] T083 [P] [US6] Criar as exceções de domínio `ReservationConflictException` (409, `reservation_conflict`) e `SpaceInactiveException` (409, `space_inactive`). Arquivos: `app/Exceptions/Domain/ReservationConflictException.php`, `app/Exceptions/Domain/SpaceInactiveException.php`. Aceite: CA-06.2, CA-06.4.
- [X] T084 [US6] Estender `ReservationRepository` com `createConfirmedUnderSpaceLock(spaceId, attributes, guard)`: transação, `FOR UPDATE` da linha do espaço (se o espaço **não existir**, passa `null` ao *guard*, que decide — o Repository não escolhe o código HTTP), *guard* do Service com o espaço travado, consulta de sobreposição `[início, fim)`, `INSERT` (com o `user_id` recebido do Service) e carregamento de relações; traduzir SQLSTATE `23P01` no mesmo conflito. Arquivo: `app/Repositories/ReservationRepository.php`. Cita `reservations.space_id`, `reservations.user_id`, `reservations.starts_at`, `reservations.ends_at`, `reservations.status` (data-model.md). Aceite: CA-06.1, CA-06.2, CA-06.4, CA-06.5, RN-06, RN-09.
- [X] T085 [US6] Criar `ReservationService::create(User $actor, dados)`: (a) a **identidade do responsável vem exclusivamente do usuário autenticado** (`$actor->id`, passado pelo Controller a partir de `$request->user()`); o `user_id` nunca é lido do corpo (a chave é rejeitada no Request); (b) **espaço inexistente → HTTP 422** com erro em `space_id` (`ValidationException`, decidido no *guard* sob o lock; **não** 404); (c) espaço inativo → 409 `space_inactive`; (d) **precisão de minuto**: defesa em profundidade — rejeita (422) instantes com segundos ≠ 0, conforme o plano (R3), além do Request; (e) normaliza para America/Fortaleza e aplica RN-03/04/05/11 **dentro do *guard*** (instante lido após o lock); sem queries. Arquivo: `app/Services/ReservationService.php`. Aceite: CA-06.1–CA-06.5, CA-06.7, RN-01–RN-06, RN-11, RN-13.
- [X] T086 [P] [US6] Criar `ReservationResource` (`id`, `space{id,name}`, `starts_at`/`ends_at` ISO 8601 `-03:00`, `status`, `created_at`, `cancelled_at`), sem consultas na serialização. Arquivo: `app/Http/Resources/ReservationResource.php`. Aceite: CA-06.1.
- [X] T087 [US6] Criar `ReservationController::store` (fino) e a rota registrada `POST reservations` (URL final `POST /api/reservations`) sob `auth:sanctum`. Arquivos: `app/Http/Controllers/Api/ReservationController.php`, `routes/api.php`. Aceite: CA-06.1.
- [X] T088 [US6] Executar os testes da US-06 e `sail pint --test`; registrar em `specs/001-reserva-facil-mvp/evidence/us6.md`.

**Checkpoint 7 (revisão humana)**: núcleo P1 completo (US-01, 02, 03, 06). Revisar o código do `ReservationRepository::createConfirmedUnderSpaceLock` e do *guard* no Service antes de seguir; CA-06.6 será provado na Fase 14. **Obrigatório: a fase seguinte só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 8: User Story 4 — Consultar espaços (Prioridade: P2)

**Propósito**: **Objetivo**: listar e detalhar espaços respeitando o perfil. **Teste independente**: comum vê só ativos; admin vê todos; inativo/inexistente → 404 para comum. **Critérios**: CA-04.1 a CA-04.3. **Depende de**: Fase 6.


- [X] T089 [P] [US4] Testes Feature em português: CA-04.1 comum lista/detalha só ativos e admin vê também inativos; CA-04.2 inexistente → 404, inativo → 404 (comum) e 200 (admin); CA-04.3 campos retornados sem dados pessoais de reservas; sem token → 401. Arquivo: `tests/Feature/Spaces/ConsultaDeEspacosTest.php`. Aceite: CA-04.1–CA-04.3.
- [X] T090 [US4] Estender `SpaceRepository` com consultas **neutras** (sem conhecer perfis): `listAll()`, `listActive()` (ou `list(bool $onlyActive)`), ordenadas por nome, e `findById(id)`. O Repository apenas filtra e consulta; **não** decide visibilidade. Arquivo: `app/Repositories/SpaceRepository.php`. Aceite: CA-04.1, CA-04.2.
- [X] T091 [US4] Estender `SpaceService` com `list(User $actor)` e `show(User $actor, id)`: a **decisão de visibilidade conforme o perfil fica no Service** (administrador vê todos; usuário comum vê apenas ativos); o Service escolhe qual consulta pedir ao Repository e aplica 404 via `SpaceNotFoundException` quando o espaço é inexistente ou inativo para o usuário comum. Arquivo: `app/Services/SpaceService.php`. Aceite: CA-04.1, CA-04.2, RN-12.
- [X] T092 [US4] Estender `SpaceController` com `index` e `show` e as rotas registradas `GET spaces` e `GET spaces/{space}` (URLs finais `GET /api/spaces` e `GET /api/spaces/{space}`) sob `auth:sanctum`. Arquivos: `app/Http/Controllers/Api/SpaceController.php`, `routes/api.php`. Aceite: CA-04.1–CA-04.3.
- [X] T093 [US4] Executar os testes da US-04 e `sail pint --test`; registrar em `specs/001-reserva-facil-mvp/evidence/us4.md`.

**Checkpoint 8**: US-04 verificada. **Obrigatório: a fase seguinte só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 9: User Story 5 — Consultar disponibilidade (Prioridade: P2)

**Propósito**: **Objetivo**: mostrar intervalos ocupados e livres de um espaço por data. **Teste independente**: ordenação, hoje com arredondamento, 404/409 conforme perfil e estado. **Critérios**: CA-05.1 a CA-05.5. **Depende de**: Fases 6 e 7.


- [X] T094 [P] [US5] Testes Unit em português do `AvailabilityCalculator`: livres sem sobreposição, ordenação, dia sem reservas, totalmente ocupado (`free` vazio), várias adjacentes, sem intervalos negativos/duração zero, hoje com início arredondado (10:15:30 → 10:16:00; 10:15:00) e após o fechamento (`free` vazio). Arquivo: `tests/Unit/AvailabilityCalculatorTest.php`. Aceite: CA-05.1, CA-05.3.
- [X] T095 [P] [US5] Testes Feature em português (reservas por *factory*, incluindo `cancelled`): CA-05.1 funcionamento + ocupados + livres; CA-05.2 canceladas e reservas de outros espaços não ocupam; CA-05.3 dia sem reservas e hoje com tempo passado; CA-05.4 data ausente/inválida/passada → 422, espaço inexistente → 404 (comum e admin), inativo → 404 (comum) e 409 (admin), sem nomes de outros responsáveis; CA-05.5 consulta não grava dados e uma reserva feita depois da consulta (via `POST /reservations`, Fase 7) é revalidada na criação (conflito). Arquivo: `tests/Feature/Availability/DisponibilidadeTest.php`. Aceite: CA-05.1–CA-05.5, RN-05, RN-07.
- [X] T096 [P] [US5] Criar `AvailabilityCalculator` (função pura: janela do dia, ocupados, livres; hoje: início = `max(abertura, ceilToMinute(agora))`). Arquivo: `app/Support/AvailabilityCalculator.php`. Aceite: CA-05.1, CA-05.3.
- [X] T097 [P] [US5] Criar `AvailabilityRequest` (`date` obrigatória, formato `Y-m-d`, local, hoje ou futura). Arquivo: `app/Http/Requests/AvailabilityRequest.php`. Aceite: CA-05.4.
- [X] T098 [US5] Estender `ReservationRepository` com `confirmedIntersecting(spaceId, windowStart, windowEnd)` (ordenadas, sem dados pessoais). Arquivo: `app/Repositories/ReservationRepository.php`. Cita `reservations.starts_at`, `reservations.ends_at`, `reservations.status` (data-model.md). Aceite: CA-05.1, CA-05.2.
- [X] T099 [US5] Criar `AvailabilityService` (obtém o espaço via Repository: inexistente → 404; inativo → 404 para comum e `SpaceInactiveException` 409 para admin; monta a resposta com o `AvailabilityCalculator`). Arquivo: `app/Services/AvailabilityService.php`. Aceite: CA-05.1–CA-05.5.
- [X] T100 [P] [US5] Criar `AvailabilityResource` (`space_id`, `date`, `timezone`, `opening_time`, `closing_time`, `occupied`, `free`). Arquivo: `app/Http/Resources/AvailabilityResource.php`. Aceite: CA-05.1.
- [X] T101 [US5] Criar `AvailabilityController` (fino) e a rota registrada `GET spaces/{space}/availability` (URL final `GET /api/spaces/{space}/availability`) sob `auth:sanctum`. Arquivos: `app/Http/Controllers/Api/AvailabilityController.php`, `routes/api.php`. Aceite: CA-05.1–CA-05.5.
- [X] T102 [US5] Executar os testes da US-05 e `sail pint --test`; registrar em `specs/001-reserva-facil-mvp/evidence/us5.md`.

**Checkpoint 9**: US-05 verificada (inclui regra de arredondamento). **Obrigatório: a fase seguinte só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 10: User Story 7 — Consultar minhas reservas (Prioridade: P2)

**Propósito**: **Objetivo**: listar (paginado) e detalhar as próprias reservas. **Teste independente**: cada usuário vê só as suas (inclusive admin); alheia → 403; inexistente → 404. **Critérios**: CA-07.1 a CA-07.4; RN-10. **Depende de**: Fase 7.


- [X] T103 [P] [US7] Testes Feature em português (reservas por *factory*, incluindo estado `cancelled`): CA-07.1 só reservas próprias, confirmadas e canceladas, futuras e passadas, inclusive para administrador, com paginação (`page`, `per_page`, `meta`); CA-07.2 detalhe de reserva própria (inclusive cancelada); **CA-03.5 (histórico pelo endpoint)**: após o espaço ser desativado, as reservas do responsável continuam consultáveis na lista e no detalhe; CA-07.3 reserva de outro (comum e admin) → 403; CA-07.4 lista vazia → 200 e inexistente → 404; paginação inválida → 422. Arquivo: `tests/Feature/Reservations/MinhasReservasTest.php`. Aceite: CA-07.1–CA-07.4, CA-03.5, RN-10.
- [X] T104 [P] [US7] Criar `ListReservationsRequest` (`page`, `per_page` 1–100). Arquivo: `app/Http/Requests/ListReservationsRequest.php`. Aceite: CA-07.1.
- [X] T105 [P] [US7] Criar `ReservationNotFoundException` (404) e `ReservationForbiddenException` (403, `forbidden`). Arquivos: `app/Exceptions/Domain/ReservationNotFoundException.php`, `app/Exceptions/Domain/ReservationForbiddenException.php`. Aceite: CA-07.3, CA-07.4.
- [X] T106 [US7] Estender `ReservationRepository` com `paginateByUser(userId, page, perPage)` (ordem `starts_at DESC, id DESC`, relação `space` carregada) e `findWithSpace(id)`. Arquivo: `app/Repositories/ReservationRepository.php`. Aceite: CA-07.1, CA-07.2.
- [X] T107 [US7] Estender `ReservationService` com `listMine` e `showMine` (proprietário verificado no Service → 403; inexistente → 404). Arquivo: `app/Services/ReservationService.php`. Aceite: CA-07.1–CA-07.4.
- [X] T108 [US7] Estender `ReservationController` com `index` e `show` (coleção paginada de `ReservationResource`) e as rotas registradas `GET reservations` e `GET reservations/{reservation}` (URLs finais `GET /api/reservations` e `GET /api/reservations/{reservation}`). Arquivos: `app/Http/Controllers/Api/ReservationController.php`, `routes/api.php`. Aceite: CA-07.1–CA-07.4.
- [X] T109 [US7] Executar os testes da US-07 e `sail pint --test`; registrar em `specs/001-reserva-facil-mvp/evidence/us7.md`.

**Checkpoint 10**: US-07 verificada. **Obrigatório: a fase seguinte só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 11: User Story 8 — Cancelar minha reserva (Prioridade: P2)

**Propósito**: **Objetivo**: responsável cancela reserva futura; registro preservado. **Teste independente**: cancelamento da própria futura; alheia (inclusive admin) → 403; já cancelada/em andamento/passada → 409. **Critérios**: CA-08.1 a CA-08.4; RN-07, RN-08, RN-10, RN-14. **Depende de**: Fases 7 e 10. Implementa o procedimento atômico do Plano R14.


- [X] T110 [P] [US8] Testes Feature em português: CA-08.1 cancela reserva própria futura (inclusive com o espaço desativado), status `cancelled` e `cancelled_at` registrados, registro preservado; CA-08.2 o período fica livre e outro usuário consegue reservar; CA-08.3 outro usuário e administrador → 403 sem alteração. Arquivo: `tests/Feature/Reservations/CancelamentoTest.php`. Aceite: CA-08.1–CA-08.3, RN-07, RN-08, RN-10.
- [X] T111 [P] [US8] Testes Feature em português (reservas por *factory* com margens ≥ 30 min): CA-08.4 inexistente → 404; já cancelada → 409; em andamento → 409; passada → 409; registro inalterado. Arquivo: `tests/Feature/Reservations/CancelamentoNaoElegivelTest.php`. Aceite: CA-08.4, RN-14.
- [X] T112 [P] [US8] Testes Unit em português da elegibilidade no `ReservationService::cancel` com *double* do Repository e `Carbon::setTestNow`: `agora == início` → rejeitada; 1 minuto antes → elegível; em andamento; passada. Arquivo: `tests/Unit/ElegibilidadeDeCancelamentoTest.php`. Aceite: CA-08.4, RN-14.
- [X] T113 [P] [US8] Criar `ReservationNotCancellableException` (409, `reservation_not_cancellable`). Arquivo: `app/Exceptions/Domain/ReservationNotCancellableException.php`. Aceite: CA-08.4.
- [X] T114 [US8] Estender `ReservationRepository` com `cancelIfEligible(id)` conforme R14: transação → `SELECT … FOR UPDATE` da linha da reserva → **uma única** leitura de `clock_timestamp()` **após o lock** (`ref`) → `UPDATE … SET status='cancelled', cancelled_at = :ref WHERE id = ? AND status='confirmed' AND starts_at > :ref` (mesmo `ref` na condição e em `cancelled_at`; **sem** `now()`/`CURRENT_TIMESTAMP`); zero linhas → devolve vazio. Arquivo: `app/Repositories/ReservationRepository.php`. Cita `reservations.status`, `reservations.cancelled_at`, `reservations.starts_at` (data-model.md). Aceite: CA-08.1, CA-08.4, RN-14.
- [X] T115 [US8] Estender `ReservationService` com `cancel`: carrega a reserva (404), verifica o proprietário (403), pré-checa elegibilidade com `BusinessClock` (409) e chama `cancelIfEligible`; resultado vazio → 409. Sem queries/transações/locks no Service. Arquivo: `app/Services/ReservationService.php`. Aceite: CA-08.1–CA-08.4, RN-08, RN-14.
- [X] T116 [US8] Estender `ReservationController` com `cancel` e a rota registrada `PATCH reservations/{reservation}/cancel` (URL final `PATCH /api/reservations/{reservation}/cancel`) sob `auth:sanctum` (200 com `ReservationResource`). Arquivos: `app/Http/Controllers/Api/ReservationController.php`, `routes/api.php`. Aceite: CA-08.1.
- [X] T117 [US8] Teste Feature em português do Repository com o relógio real do banco: `cancelled_at` entre o instante da requisição e o fim do teste; reserva já iniciada não muda. Arquivo: `tests/Feature/Reservations/CancelamentoAtomicoTest.php`. Aceite: CA-08.1, CA-08.4, RN-14.
- [X] T118 [US8] Executar os testes da US-08 e `sail pint --test`; registrar em `specs/001-reserva-facil-mvp/evidence/us8.md`.

**Checkpoint 11 (revisão humana)**: revisar `cancelIfEligible` (ordem lock → relógio único → UPDATE; ausência de `now()`), pois a corrida é provada na Fase 14. **Obrigatório: a fase seguinte só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 12: User Story 9 — Consultar reservas administrativas (Prioridade: P3)

**Propósito**: **Objetivo**: administrador lista todas as reservas com filtros. **Teste independente**: lista global paginada; filtros isolados e combinados; usuário comum → 403. **Critérios**: CA-09.1 a CA-09.4. **Depende de**: Fases 6 e 7.


- [X] T119 [P] [US9] Testes Feature em português: CA-09.1 lista reservas de todos os usuários e espaços (inclusive inativos e canceladas) com o responsável identificado e sem segredos, paginada; CA-09.4 usuário comum → 403 e acesso admin não permite cancelar reserva alheia. Arquivo: `tests/Feature/Admin/ListagemAdministrativaTest.php`. Aceite: CA-09.1, CA-09.4.
- [X] T120 [P] [US9] Testes Feature em português: CA-09.2 filtros por espaço, período e status isolados e combinados por E; CA-09.3 interseção de período (datas inclusivas em calendário local; dia seguinte exclusivo), sem correspondência → lista vazia, datas inválidas ou invertidas, só um limite, `space_id` inexistente e status inválido → 422. Arquivo: `tests/Feature/Admin/FiltrosAdministrativosTest.php`. Aceite: CA-09.2, CA-09.3.
- [X] T121 [US9] Criar `AdminListReservationsRequest` (`space_id` existente via Repository, `from`/`to` `Y-m-d` exigidos em conjunto, `from ≤ to`, `status` em `ReservationStatusEnum`, paginação). Arquivo: `app/Http/Requests/AdminListReservationsRequest.php`. Cita `reservations.space_id`, `reservations.status` (data-model.md). Aceite: CA-09.2, CA-09.3.
- [X] T122 [US9] Estender `ReservationRepository` com `paginateAdmin(filters)` (E lógico; período por interseção com `[início do dia de from, início do dia seguinte a to)`; eager loading de `user` e `space`; ordem determinística). Arquivo: `app/Repositories/ReservationRepository.php`. Aceite: CA-09.1–CA-09.3.
- [X] T123 [US9] Estender `ReservationService` com `adminList` (converte datas locais em instantes via `BusinessClock` e delega ao Repository). Arquivo: `app/Services/ReservationService.php`. Aceite: CA-09.2, CA-09.3.
- [X] T124 [P] [US9] Criar `AdminReservationResource` (estende os campos da reserva com `user{id,name,email}`, sem segredos). Arquivo: `app/Http/Resources/AdminReservationResource.php`. Aceite: CA-09.1.
- [X] T125 [US9] Criar `AdminReservationController::index` (fino) e a rota registrada `GET admin/reservations` em `routes/api.php` (URL final `GET /api/admin/reservations`, sem prefixo duplicado) sob `auth:sanctum` + `admin`. Arquivos: `app/Http/Controllers/Api/AdminReservationController.php`, `routes/api.php`. Aceite: CA-09.1–CA-09.4.
- [X] T126 [US9] Executar os testes da US-09 e `sail pint --test`; executar `sail artisan route:list --path=api` e conferir que existem **exatamente as 14 operações de negócio aprovadas** (register, login, me, logout; spaces: index, show, store, update; availability; reservations: store, index, show, cancel; admin/reservations), **sem** `/api/api`, **sem** rotas de exemplo e com as rotas auxiliares (`/up`, Sanctum, Swagger) identificadas à parte; registrar em `specs/001-reserva-facil-mvp/evidence/us9.md`.

**Checkpoint 12 (revisão humana obrigatória)**: as nove histórias implementadas e verdes individualmente. Revisar `sail artisan route:list`: devem existir **exatamente as 14 operações de negócio aprovadas** sob `/api` (sem `/api/api` e sem rotas de exemplo), com as rotas auxiliares do framework/Swagger listadas à parte. **Obrigatório: a Fase 13 só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 13: Testes transversais, arquitetura e rastreabilidade (CA e RN)

**Propósito**: Garantir cobertura dos 42 critérios e das 14 regras e **impor a arquitetura** por testes. Sem testes de funcionalidades fora do escopo. (Plano R9; Constituição II e V)


- [X] T127 [P] Teste Feature em português (*dataset* com **todas** as rotas protegidas): sem token e com token inválido → 401 `unauthenticated`. Arquivo: `tests/Feature/Auth/RotasProtegidasTest.php`. Aceite: CA-02.5, RN-01.
- [X] T128 [P] Testes de arquitetura (Pest Arch): Controllers/Resources/Requests/Services não usam `DB`, `Illuminate\Database\Query\*`, `Eloquent\Builder` nem Sanctum para dados; Models podem ser usados **como tipos** nessas camadas; só `app/Repositories` acessa dados; Enums terminam em `Enum`; sem funções de debug; propriedades/parâmetros que recebem Repositories terminam em `Repository`. Arquivo: `tests/Arch/CamadasTest.php`. Aceite: Constituição II, IV.
- [X] T129 [P] Teste de varredura de código-fonte em `app/Services`, `app/Http/*`: falha em chamadas diretas do Eloquent/Sanctum sobre Models (`Model::`, `->save(`, `->update(`, `->delete(`, `->fill(`, `->load(`, `->refresh(`, `->tokens(`, `->createToken(`, `->currentAccessToken(`, `->newQuery(`) cujo receptor **não** termine em `Repository` (chamadas a Repositories são legítimas; a convenção de nomes apenas evita falsos positivos e a varredura **não** substitui a revisão das responsabilidades das camadas); e verifica que `ReservationRepository::cancelIfEligible` não usa `now()`/`CURRENT_TIMESTAMP` e lê `clock_timestamp()` uma única vez após o `FOR UPDATE`. Arquivo: `tests/Arch/AcessoADadosTest.php`. Aceite: Constituição II, Plano R9/R14.
- [X] T130 Conferir (sem retrofit: as RN já foram identificadas na autoria dos testes, ver cabeçalho) que **cada RN-01 a RN-14** é verificada por ao menos um teste identificado por `->group('RN-xx')` ou ID no título, usando a tabela de rastreabilidade do `spec.md`; corrigir apenas omissões pontuais encontradas. Arquivos: `tests/Feature/**`, `tests/Unit/**`.
- [X] T131 Teste *Meta* que lê `docs/sdd/SPECIFICATION.md` e verifica: (a) cada um dos 42 CA aparece em ao menos um teste; (b) cada RN-01–RN-14 aparece; (c) nenhum ID de CA/RN citado nos testes inexiste na especificação (impede testes fora do escopo). Arquivo: `tests/Meta/RastreabilidadeTest.php`. Aceite: SC-002.
- [X] T132 Conferir a **matriz de cobertura** do `plan.md` contra os testes (todas as linhas dos casos de borda e os 'outros casos de borda'): para cada lacuna, criar o teste correspondente dentro do escopo; registrar a verificação em `specs/001-reserva-facil-mvp/evidence/test-coverage-check.md`.
- [X] T133 Executar `sail artisan test` (suíte atual) e `sail pint --test`; registrar os resultados em `specs/001-reserva-facil-mvp/evidence/phase13.md`.

**Checkpoint 13 (revisão humana)**: conferir o relatório de cobertura (42 CA e 14 RN) e que os testes Arch/varredura reprovam violações de camada. **Obrigatório: a fase seguinte só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 14: Testes de concorrência real com PostgreSQL

**Propósito**: Provar CA-06.6 e RN-09 com processos PHP independentes, pilha HTTP completa, dados commitados e isolamento exato em `reserva_facil_test`. (Plano R10)


- [X] T134 Criar o script do processo filho: inicializa a aplicação (`APP_ENV=testing`) com a configuração de conexão recebida do pai, **recusa-se a executar** se o `DB_DATABASE` recebido ou `current_database()` ≠ `reserva_facil_test`, constrói a `Request` a partir do JSON recebido por stdin (token, método, URL, corpo), abre a conexão, escreve `READY`, aguarda o instante `go_at` e despacha ao *kernel* HTTP; imprime `{status, code, body}`. Arquivo: `tests/Support/concurrent_request.php`. Aceite: CA-06.6.
- [X] T135 Criar o *helper* Pest da orquestração: monta o ambiente explícito dos filhos a partir da **configuração efetiva da conexão PostgreSQL do processo pai** (`APP_ENV=testing`, `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`), exigindo `DB_DATABASE=reserva_facil_test` (aborta antes de iniciar filhos se for outro) e **sem** registrar credenciais em evidências, logs ou saídas dos testes, inicia N processos com `Symfony\Component\Process`, espera `READY` de todos (com *timeout*), envia o mesmo `go_at ≈ agora + 300 ms`, coleta saídas e falha em *timeout*; confirma dados *commitados* e a guarda do banco antes de truncar. Arquivo: `tests/Concurrency/Support/ConcurrentRunner.php`. Aceite: CA-06.6, Constituição V.
- [X] T136 Testes em português (grupo `concurrency`): 2 processos mesmo espaço e mesmo intervalo → **exatamente um 201 e um 409** (`reservation_conflict`); 8 processos → um 201 e sete 409; uma única linha confirmada. Arquivo: `tests/Concurrency/CriacaoSimultaneaTest.php`. Aceite: CA-06.6, RN-09.
- [X] T137 Testes em português: 2 processos com intervalos **parcialmente sobrepostos** (10:00–11:00 × 10:30–11:30) e 2 com intervalo **contido** (10:00–11:00 × 10:15–10:45), sem conflito prévio → em cada par, **exatamente um 201 e um 409**; uma única reserva confirmada e nenhuma sobreposição no banco. Arquivo: `tests/Concurrency/SobreposicaoParcialSimultaneaTest.php`. Aceite: CA-06.6, RN-06, RN-09.
- [X] T138 Testes em português: reservas **adjacentes** simultâneas (10–11 e 11–12) → ambos 201; **espaços distintos** com o mesmo intervalo → ambos 201. Arquivo: `tests/Concurrency/SemConflitoSimultaneoTest.php`. Aceite: CA-06.5, CA-06.6.
- [X] T139 Testes em português: criação × **desativação** do mesmo espaço (resultado A: 201 + desativação 200 com reserva **preservada e confirmada**; resultado B: desativação primeiro e criação 409 `space_inactive` sem linha; estado final sempre inativo) e criação × **alteração de horário** (A: 201 e alteração 409 `space_hours_conflict`; B: alteração 200 e criação 422; nunca ambas com sucesso). Arquivo: `tests/Concurrency/EstadoDoEspacoSimultaneoTest.php`. Aceite: CA-03.5, CA-03.6, RN-02, RN-05, RN-09.
- [X] T140 Teste em português: **cancelamento duplo** simultâneo da mesma reserva → um 200 e um 409 (`reservation_not_cancellable`), um único `cancelled_at`. Arquivo: `tests/Concurrency/CancelamentoDuploSimultaneoTest.php`. Aceite: CA-08.4, RN-14.
- [X] T141 Teste em português da **Exclusion Constraint** com **duas conexões PostgreSQL independentes** e dados commitados: sobreposta após commit → `23P01`; adjacente e sobreposta cancelada → aceitas; com a transação da conexão A aberta, a conexão B com `lock_timeout` curto → `55P03`; após rollback de A, B é aceita. Inserts diretos são *fixtures* de teste. Arquivo: `tests/Concurrency/RestricaoDeExclusaoTest.php`. Aceite: RN-06, RN-09.
- [X] T142 Teste em português da guarda de isolamento dos testes de concorrência: o filho **falha** se o banco não for exatamente `reserva_facil_test`, e o pai aborta antes de truncar. Arquivo: `tests/Concurrency/IsolamentoDoBancoTest.php`. Aceite: Constituição V.
- [X] T143 Executar `sail artisan test --group=concurrency` **mais de uma vez** para detectar instabilidade e registrar resultados e tempos em `specs/001-reserva-facil-mvp/evidence/concurrency.md`. Não declarar aprovado sem execução real.

**Checkpoint 14 (revisão humana)**: o responsável inspeciona o teste e a evidência (códigos 201/409, estado final do banco, isolamento em `reserva_facil_test`). **Obrigatório: a fase seguinte só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 15: Documentação OpenAPI e Swagger UI

**Propósito**: Documentar os 14 endpoints (L5-Swagger 12) com segurança Bearer, exemplos e respostas, equivalente a `contracts/openapi.yaml`; interface restrita a ambientes autorizados. (Plano R11)


- [X] T144 Criar a base OpenAPI por atributos PHP: `info`, servidor, esquema de segurança `bearerAuth`, tags (`Auth`, `Spaces`, `Availability`, `Reservations`, `Admin`) e respostas de erro reutilizáveis (`Unauthenticated`, `Forbidden`, `NotFound`, `ValidationFailed`, `TooManyAttempts`). Arquivo: `app/OpenApi/OpenApiSpec.php`.
- [X] T145 Declarar os *schemas* (`User`, `Space`, `Reservation`, `AdminReservation`, `Interval`, `AvailabilityResponse`, `LoginResponse`, `Error`, `ValidationError`, `PageMeta`, requests de cadastro/login/espaço/reserva). Arquivo: `app/OpenApi/Schemas.php`. Aceite: Constituição V.
- [X] T146 [P] Documentar `register`, `login`, `me`, `logout` com exemplos fictícios e respostas (201/200/204/401/422/429). Arquivo: `app/OpenApi/AuthOperations.php`. Aceite: CA-01.x, CA-02.x.
- [X] T147 [P] Documentar `GET/POST /spaces`, `GET/PATCH /spaces/{space}` com 200/201/401/403/404/409/422. Arquivo: `app/OpenApi/SpaceOperations.php`. Aceite: CA-03.x, CA-04.x.
- [X] T148 [P] Documentar `GET /spaces/{space}/availability` (parâmetro `date`; 200/401/404/409/422). Arquivo: `app/OpenApi/AvailabilityOperations.php`. Aceite: CA-05.x.
- [X] T149 [P] Documentar `POST/GET /reservations`, `GET /reservations/{reservation}`, `PATCH /reservations/{reservation}/cancel` (200/201/401/403/404/409/422). Arquivo: `app/OpenApi/ReservationOperations.php`. Aceite: CA-06.x, CA-07.x, CA-08.x.
- [X] T150 [P] Documentar `GET /admin/reservations` com filtros `space_id`, `from`, `to`, `status`, `page`, `per_page` (200/401/403/422). Arquivo: `app/OpenApi/AdminOperations.php`. Aceite: CA-09.x.
- [X] T151 Configurar `config/l5-swagger.php` (varredura de `app/OpenApi`, rota `/api/documentation`, `generate_always=false`) e o **desligamento da UI fora de `local`/`testing`** por variável de ambiente (nome conforme a configuração publicada), documentando-a em `.env.example`. Arquivos: `config/l5-swagger.php`, `.env.example`. Aceite: Constituição V.
- [X] T152 Gerar a documentação (`sail artisan l5-swagger:generate`) e conferir que `storage/api-docs/api-docs.json` existe, é JSON válido e **está ignorado pelo Git** (`git check-ignore`; o contrato versionado continua em `specs/001-reserva-facil-mvp/contracts/openapi.yaml`); registrar em `specs/001-reserva-facil-mvp/evidence/openapi.md`.
- [X] T153 Teste Feature em português: cada uma das **14 operações de negócio** (filtradas de `route:list`, excluindo rotas auxiliares como `up`, Sanctum e Swagger/`api/documentation`/`oauth2-callback`) possui operação em `api-docs.json`, com exemplos e respostas; **falha** (não ignora) se o arquivo não existir, orientando a geração prévia. Arquivo: `tests/Feature/Docs/CoberturaOpenApiTest.php`. Aceite: Constituição V.
- [X] T154 Comparar a documentação gerada com `specs/001-reserva-facil-mvp/contracts/openapi.yaml` (operações, códigos, schemas) com verificação ad hoc **não versionada**; registrar divergências em `specs/001-reserva-facil-mvp/evidence/openapi.md`; **sem** alterar o contrato aprovado (divergências vão para decisão humana).
- [ ] T155 **Verificação manual registrada**: abrir `http://localhost/api/documentation`, autenticar com Bearer e executar o fluxo completo do `quickstart.md` §5; registrar passos e resultados (sem tokens reais nas capturas) em `specs/001-reserva-facil-mvp/evidence/swagger-manual.md`. Aceite: SC-005. **Situação (Checkpoint 15): aprovada com ressalva, NÃO integralmente executada.** O responsável executou na Swagger UI apenas parte do fluxo (carga da UI, login/Authorize Bearer, GET /me, POST /spaces, cadastro e login de usuário comum, POST /reservations 201 e sobreposição 409) e dispensou expressamente os demais passos; o fluxo completo foi comprovado por 17 chamadas HTTP e pelos testes automatizados. Detalhes em `evidence/swagger-manual.md`.

**Checkpoint 15 (revisão humana)**: o responsável aprova a documentação interativa e a verificação manual do fluxo. **Obrigatório: a fase seguinte só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 16: Pipeline de CI (GitHub Actions)

**Propósito**: CI reproduzível com PostgreSQL 17, lockfile, Pint, geração OpenAPI **antes** da suíte e testes completos. (Plano R12)


- [X] T156 Criar `.github/workflows/ci.yml`: gatilhos `pull_request` e `push` em `main`; `permissions: contents: read`; serviço `postgres:17-alpine` com *healthcheck* e banco `reserva_facil_test`; exportar para os passos de teste `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE=reserva_facil_test`, `DB_USERNAME` e `DB_PASSWORD` conforme o serviço PostgreSQL (credenciais descartáveis do próprio workflow, sem *secrets* de produção e sem registro em logs ou evidências), de modo que os filhos da concorrência as recebam do pai; `setup-php` (PHP 8.5, `pdo_pgsql`, `pgsql`, `mbstring`, `intl`); `composer install` pelo lockfile; `.env` a partir de `.env.example` + `key:generate`; **ordem**: (1) `pint --test`; (2) `l5-swagger:generate` (recria `storage/api-docs/`, ignorado pelo Git) + verificação de JSON válido; (3) `pest` completo (Feature, Unit, Arch, Meta, Contrato, Concurrency). Arquivo: `.github/workflows/ci.yml`.
- [X] T157 Fixar as ações por versão/SHA **verificados** na documentação oficial (sem inventar SHAs) e registrar as versões em `specs/001-reserva-facil-mvp/evidence/ci.md`. Arquivo: `.github/workflows/ci.yml`.
- [X] T158 Validar localmente a sintaxe YAML do workflow e reproduzir os passos (1)–(3) contra o PostgreSQL local; registrar em `specs/001-reserva-facil-mvp/evidence/ci.md`.
- [X] T159 **Condicionada à autorização expressa do responsável para publicar no GitHub.** Enquanto o trabalho estiver apenas no repositório local, registrar em `specs/001-reserva-facil-mvp/evidence/ci.md` que a **execução remota da CI NÃO foi realizada** e **não declarar** que a CI remota passou; somente após autorização, publicar (sem push automático), observar uma execução real e registrar o resultado verdadeiro. Arquivo: `specs/001-reserva-facil-mvp/evidence/ci.md`. **Situação (Fase 16, histórico): NÃO concluída; execução remota da CI NÃO realizada** (sem publicação nem push). **Situação atual (2026-12-18): CONCLUÍDA** — o responsável publicou o repositório e o PR #1 executou a CI remota com sucesso (commit `36f9bbd`, PHP 8.5, PostgreSQL 17, 720 testes / 3055 asserções); registrado em `evidence/ci.md` §5.

**Checkpoint 16 (revisão humana obrigatória)**: o responsável aprova o workflow; publicação/push e a execução remota da CI somente sob autorização expressa — até lá a CI remota consta como **não realizada**. **Obrigatório: a Fase 17 só começa com a autorização expressa de Laiendes Santana.**

---

## Fase 17: Validação final de conformidade, documentação e entrega

**Propósito**: Evidência final para a convergência e a aprovação do MVP. `/speckit-converge` é executado pelo responsável. (Constituição VI; SDD_GUIDE §9)


- [X] T160 Executar a suíte completa **sequencialmente** (nunca em paralelo, pois os testes usam o mesmo banco `reserva_facil_test`) na ordem: `sail pint --test`, `sail artisan l5-swagger:generate`, `sail artisan test` (inclui `--group=concurrency`); registrar saídas e versões efetivas dos pacotes (`composer show`) em `specs/001-reserva-facil-mvp/evidence/final-run.md`.
- [X] T161 Verificar `sail artisan route:list` completo: **exatamente as 14 operações de negócio aprovadas** sob `/api`, sem prefixo duplicado (`/api/api`), sem rotas de exemplo (`/api/user`, rota `/` de boas-vindas), listando **separadamente** as rotas auxiliares do framework e do Swagger (`/up`, rotas de Sanctum, `/api/documentation`, `/docs`, `oauth2-callback`) para aprovação; registrar em `specs/001-reserva-facil-mvp/evidence/final-routes.md`.
- [X] T162 Auditar o Git: `.env`, `.env.testing`, `vendor/`, tokens, senhas e dados pessoais **ausentes** (`git ls-files`, `git status --short`); admin de demonstração só por comando local; registrar em `specs/001-reserva-facil-mvp/evidence/final-audit.md`.
- [X] T163 Executar o roteiro de demonstração do `quickstart.md` §5 (passos 1–12) com **dados fictícios** e data futura real; registrar o resultado (sem tokens completos) em `specs/001-reserva-facil-mvp/evidence/demo.md`. Aceite: SC-005.
- [X] T164 Atualizar o `README.md` do projeto para os comandos e versões **reais** (pré-requisitos, Sail, provisionamento do admin com prompt oculto, testes, Swagger, CI), sem credenciais nem dados da WRTecnologia. Arquivo: `README.md`.
- [X] T165 Elaborar o relatório de conformidade com a Constituição I–VI e o `spec.md` (US-01–US-09, 42 CA, 14 RN, matriz de permissões, casos de borda, fora do escopo): marcar cada item como *verificado por teste*, *verificação manual*, *incompleto* ou *não executado*; a **CI remota** consta como *não executado* enquanto não houver publicação autorizada; sem implementar nem alterar regras. Arquivo: `specs/001-reserva-facil-mvp/evidence/conformance-report.md`. Aceite: SC-002.
- [X] T166 Percorrer o checklist final do `SDD_GUIDE.md` §9 e registrar o estado de cada item (CA mapeados, concorrência real, testes e Pint, Swagger, CI **configurada** — e **CI remota: não executada** até a publicação autorizada —, README, segredos, diffs revisados) em `specs/001-reserva-facil-mvp/evidence/final-checklist.md`.
- [X] T167 Preparar o pacote para a convergência: indicar ao responsável que execute `/speckit-converge` (não executado por esta lista) e listar as lacunas conhecidas, se houver.

**Checkpoint 17 (aprovação final obrigatória)**: o responsável revisa a evidência, executa `/speckit-converge` se desejar, aprova a entrega e decide commits e publicação.

---

## Dependências e ordem de execução

### Entre fases

- Fase 1 → Fase 2 → Fase 3 (**bloqueante** para todas as histórias).
- Fase 3 → Fase 4 (US-01) → Fase 5 (US-02) → Fase 6 (US-03) → Fase 7 (US-06).
- Fase 8 (US-04) depende da Fase 6; Fase 9 (US-05) depende das Fases 6–7; Fase 10 (US-07) depende da Fase 7; Fase 11 (US-08) depende das Fases 7 e 10; Fase 12 (US-09) depende das Fases 6–7.
- Fases 8, 9 e 12 não dependem entre si após a Fase 7, mas **são executadas sequencialmente** (numeração = prioridade), cada uma com checkpoint humano obrigatório.
- Fase 13 depende das Fases 4–12. Fase 14 depende das Fases 6, 7 e 11. Fase 15 depende das Fases 4–12 (rotas e Resources). Fase 16 depende das Fases 13–15. Fase 17 depende de todas.

### Dentro das fases

- Testes da história (`[P]`) são escritos primeiro e devem **falhar**; em seguida: Requests/Resources/Exceções (`[P]`) → Repository → Service → Controller/rotas → execução.
- Repository antes de Service antes de Controller (camadas). `routes/api.php`, `ReservationRepository.php`, `ReservationService.php` e `ReservationController.php` são editados por várias histórias: **não** paralelizar edições do mesmo arquivo.
- Principais cadeias: `T045` (UserRepository) → `T056` → `T057`; `T072`/`T073` → `T074` → `T076`; `T084` → `T085` → `T087`; `T114` → `T115` → `T116`; `T134` → `T135` → testes de concorrência.

## Exemplos de execução paralela

- **Fase 1**: `T002`, `T003`, `T004`, `T005`, `T006` (arquivos de evidência distintos).
- **Fase 3** (autoria): `T020`, `T031`; migrations, factories e testes que dependem de Models/`BusinessClock` seguem em ordem.
- **US-03** (autoria): testes `T065`, `T066`, `T067`, `T068` e Requests `T069`, `T070`; execuções sempre seriais.
- **US-06**: testes `T078`, `T079`, `T080`, `T081` e `T082`, `T083`, `T086`.
- **Fase 14**: **sem tarefas paralelas** — os testes de concorrência são destrutivos e compartilham `reserva_facil_test`; ordem: `T134` → `T135` → `T136` … `T142` → `T143`.
- **Fase 15** (autoria, após `T144` e `T145`): `T146`, `T147`, `T148`, `T149`, `T150`.

## Estratégia de implementação

1. **Fundação** (Fases 1–3) com checkpoints; nada de história antes da Fase 3 aprovada.
2. **MVP incremental P1**: US-01 → US-02 → US-03 → US-06; parar e validar no Checkpoint 7.
3. **P2**: US-04, US-05, US-07, US-08, validando cada checkpoint.
4. **P3**: US-09.
5. **Qualidade**: Fases 13–14 (rastreabilidade, arquitetura, concorrência), depois OpenAPI, CI e validação final.
6. Cada fase termina com checkpoint humano; o responsável decide commits.

## Notas

- O `quickstart.md` e o `contracts/openapi.yaml` são referência de validação; divergências na implementação vão para decisão humana, **sem** alterar artefatos aprovados silenciosamente.
- Nenhuma tarefa cria exclusão definitiva, edição/reagendamento de reserva, recuperação de senha, refresh token, frontend ou qualquer item da seção "Fora do escopo" do `spec.md`.
