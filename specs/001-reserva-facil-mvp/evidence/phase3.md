# Evidência T023–T029 — Sanctum, Pest 5, Pint, L5-Swagger, ambiente de testes e guarda

**Data**: 2026-12-18 · **Resultado: APROVADO** · Nenhuma migration foi executada (verificado: `reserva_facil` e `reserva_facil_test` com 0 tabelas). Nenhuma credencial exibida ou registrada.

## T023 — Sanctum (`install:api`)

`sail artisan install:api --without-migration-prompt --no-interaction` (a opção suprime a pergunta que, por padrão, oferece executar as migrations; nenhuma foi executada). Instalou `laravel/sanctum` 4.5.0 e publicou `routes/api.php`, `config/sanctum.php` e `database/migrations/2026_12_18_042531_create_personal_access_tokens_table.php`. O comando avisou que **não** conseguiu registrar o `api:` em `bootstrap/app.php` (o `web:` fora removido na T013); o registro foi feito manualmente (`api: __DIR__.'/../routes/api.php'`). Pendências para tarefas posteriores: a rota de exemplo `GET api/user` será removida na T043 e a *trait* `HasApiTokens` do `User` pertence às tarefas de modelo (Fase 3, adiante).

## T024 — Pest 5

`composer remove --dev phpunit/phpunit --no-update` e `composer require --dev 'pestphp/pest:^5.0' 'pestphp/pest-plugin-laravel:^5.0' --with-all-dependencies` (sem `--ignore-platform-reqs`). Versões: `pestphp/pest` 5.4.0, `pestphp/pest-plugin-laravel` 5.0.1, `phpunit/phpunit` 13.4.7 (exigido pelo Pest 5). `sail pest --init` criou `tests/Pest.php`; removidos `tests/Feature/ExampleTest.php` e `tests/Unit/ExampleTest.php`.

## T025 — Pint

`laravel/pint` 1.33.0 já vinha no esqueleto (não reinstalado). `pint.json` com o preset `laravel`. `sail pint --test` como linha de base: passou, depois de formatar `config/l5-swagger.php` (publicado pelo pacote, na T026) com o próprio Pint.

## T026 — L5-Swagger

`sail composer require 'darkaonline/l5-swagger:^12.0'`: `darkaonline/l5-swagger` 12.0.1, `zircote/swagger-php` 7.15.0, `swagger-api/swagger-ui` v5.36.0. `vendor:publish` copiou `config/l5-swagger.php` e também as *views* para `resources/views/vendor/l5-swagger`; as *views* foram **removidas** (o pacote usa as próprias; mantém o projeto sem `resources/`). Documentação **não** gerada (`storage/api-docs/` não existe).

## T027 — Ambiente de teste

`phpunit.xml`: `APP_ENV=testing`, `DB_CONNECTION=pgsql` e `DB_DATABASE=reserva_facil_test` com `force="true"`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`; sem SQLite e sem credenciais. Host, porta, usuário e senha vêm de `.env.testing`, **local, não versionado** (ignorado pelo Git, permissão 600), com host `pgsql` e o mesmo usuário e a senha atual do `.env`. O teste "conecta somente ao PostgreSQL reserva_facil_test com as credenciais locais" confirmou, no contêiner do Sail, driver `pgsql` e `current_database()` = `reserva_facil_test` com a nova senha.

## T028 — Guarda do banco de testes

Passo 0 (verificação no código instalado, `vendor/laravel/framework/src/Illuminate/Foundation/Testing`):

- `RefreshDatabase::refreshDatabase()` chama `beforeRefreshingDatabase()` **antes** de `refreshTestDatabase()` (migração). `DatabaseTruncation::truncateDatabaseTables()` chama `beforeTruncatingDatabase()` antes de `migrate:fresh` e de truncar. Os dois *hooks* existem e disparam antes da operação destrutiva.
- Porém são métodos de **trait**, aplicada pelo Pest à classe filha gerada: um método de mesmo nome definido em `Tests\TestCase` (classe pai) seria **sobrescrito** pela trait, e a guarda deixaria de rodar.
- **Mecanismo equivalente adotado**: `Tests\TestCase` sobrescreve (a) `refreshApplication()`, que valida a configuração (conexão padrão `pgsql` e nome **exatamente** `reserva_facil_test`), e (b) `setUpTraits()`, que valida também `SELECT current_database()` **antes** de `parent::setUpTraits()`, o único ponto que aciona `RefreshDatabase`, `DatabaseMigrations`, `DatabaseTruncation` e seus *hooks*. Os métodos estáticos públicos `validarNomeDoBanco`, `validarConfiguracaoDeTestes` e `validarConexaoDeTestes` serão chamados também antes de qualquer `migrate`/`truncate` da concorrência (T135).

`tests/Pest.php`: `RefreshDatabase` em `Unit` e nos diretórios de `Feature`, **exceto `Feature/Infra`** (testes da guarda, que não migram o banco); o grupo `concurrency` sem transação será registrado nas tarefas de concorrência.

## T029 — Testes da guarda

`tests/Feature/Infra/BancoDeTestesTest.php` (Pest, em português), executado com `sail pest tests/Feature/Infra`: **12 testes, 27 asserções, aprovados**. Cobrem: aceita exatamente `reserva_facil_test`; reprova `reserva_facil`, `reserva_facil_test2`, `x_test`, `RESERVA_FACIL_TEST`, nome com espaço, vazio e nulo; reprova configuração com outro banco ou com driver diferente de `pgsql`; conexão real ao banco de testes com as credenciais locais; e que a guarda executa **antes** do `RefreshDatabase` (com banco inválido, o ciclo de refresh não inicia, nenhum evento é registrado e nenhuma consulta é feita; com o banco correto, o *hook* e a etapa de migração rodam depois da guarda; a migração real foi substituída por um *stub*, sem tocar no banco).

## Dependência da T037

Nenhum teste executado depende das migrations pendentes. A suíte comum (`Unit` e `Feature` fora de `Infra`) usa `RefreshDatabase`: a primeira execução migraria `reserva_facil_test`, o que só deve ocorrer **depois** das T032 a T034 e com a guarda aprovada. Até lá não há testes nesses diretórios. A verificação do `EXCLUDE` e a migração do banco de desenvolvimento ficam para a T037.

## Verificações finais

`sail pint --test` passou; `reserva_facil` e `reserva_facil_test` com 0 tabelas e `btree_gist` não instalado no banco de testes; rotas: `api/user` (a remover na T043), documentação do L5-Swagger, `sanctum/csrf-cookie`, `storage/{path}` e `up`.

Versões: Laravel 13.48.0; Sanctum 4.5.0; Pest 5.4.0; Pest Laravel 5.0.1; PHPUnit 13.4.7; L5-Swagger 12.0.1; swagger-php 7.15.0; Pint 1.33.0; Sail 1.72.0.

---

# Evidência T030–T036 — Configuração, Enums, migrations, Models e Factories

**Data**: 2026-12-18 · **Nenhuma migration foi executada** (nem em `reserva_facil`, nem em `reserva_facil_test`); nenhum teste que acione `RefreshDatabase` foi executado. Verificado ao final: os dois bancos com **0 tabelas** e `btree_gist` **não** instalado.

## Arquivos

Criados: `config/reservafacil.php`; `app/Enums/UserRoleEnum.php`, `app/Enums/ReservationStatusEnum.php`; `database/migrations/2026_12_18_000001_create_spaces_table.php`, `…_000002_create_reservations_table.php`; `app/Models/Space.php`, `app/Models/Reservation.php`; `database/factories/SpaceFactory.php`, `database/factories/ReservationFactory.php`.
Modificados: `config/app.php` (`timezone` = `env('APP_TIMEZONE', 'UTC')`); `database/migrations/0001_01_01_000000_create_users_table.php`; `app/Models/User.php`; `database/factories/UserFactory.php`.

## Restrições de integridade definidas (data-model.md)

| Tabela | Campo | Definição |
|---|---|---|
| `users` | `name`, `email`, `password` | `varchar(255)` NOT NULL; `users.email` UNIQUE (`users_email_unique`) e `CHECK (email = lower(email))` |
| `users` | `role` | `varchar(20)` NOT NULL, padrão `'user'`, `CHECK (role IN ('user','admin'))` |
| `users` | timestamps | `timestamptz(6)`; sem `email_verified_at` e `remember_token`; sem `sessions` e `password_reset_tokens` |
| `spaces` | `name` / `description` | `varchar(255)` NOT NULL / `text` NULL |
| `spaces` | `capacity` | `integer` NOT NULL, `CHECK (capacity > 0)` |
| `spaces` | `opening_time`, `closing_time` | `time(0)` NOT NULL, `CHECK (opening_time < closing_time)` |
| `spaces` | `is_active` | `boolean` NOT NULL, padrão `true` |
| `reservations` | `space_id`, `user_id` | `bigint` NOT NULL, FK para `spaces(id)` / `users(id)` com **ON DELETE RESTRICT** |
| `reservations` | `starts_at`, `ends_at` | `timestamptz(6)` NOT NULL, `CHECK (ends_at > starts_at)` |
| `reservations` | `status` | `varchar(20)` NOT NULL, padrão `'confirmed'`, `CHECK (status IN ('confirmed','cancelled'))` |
| `reservations` | `cancelled_at` | `timestamptz(6)` NULL, `CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL))` |
| `reservations` | exclusão | `CREATE EXTENSION IF NOT EXISTS btree_gist` e `EXCLUDE USING gist (space_id WITH =, tstzrange(starts_at, ends_at, '[)') WITH &&) WHERE (status = 'confirmed')` (`reservations_no_overlap_exclude`) |
| `reservations` | índices | `(user_id, starts_at DESC, id DESC)`, `(space_id, starts_at)`, `(status, starts_at)` |

O SQL bruto (`CHECK`, `EXCLUDE`, índices e a extensão) existe **somente** nas migrations. O `down()` de `reservations` não remove a extensão (é do banco inteiro).

## Models, Enums e Factories

- Enums: `UserRoleEnum` (`User`, `Admin` = `user`, `admin`) e `ReservationStatusEnum` (`Confirmed`, `Cancelled` = `confirmed`, `cancelled`).
- `User`: `HasApiTokens`; cast `password` = `hashed` e `role` = `UserRoleEnum`; `#[Fillable]` só `name`, `email`, `password` (**`role` não é preenchível por requisição**); `#[Hidden]` `password`; `hasMany(Reservation)`.
- `Space`: casts `capacity` (inteiro) e `is_active` (booleano); `opening_time`/`closing_time` expostos como texto `H:i`; `hasMany(Reservation)`.
- `Reservation`: casts `starts_at`/`ends_at`/`cancelled_at` (datetime) e `status` (`ReservationStatusEnum`); `belongsTo(User)` e `belongsTo(Space)`.
- Nenhum Model contém consultas ou regras de negócio.
- Factories: `User` (padrão `user`; estado `admin`), `Space` (08:00–18:00, ativo; estado `inactive`), `Reservation` (confirmada e futura; estados `cancelled`, `past`, `ongoing`, `future` relativos ao instante atual, todos com margem ≥ 30 min: passada termina há 2 h; em andamento começou há 1 h e termina em 1 h; futura começa em 2 h).
- Config: `reservafacil.timezone` = `America/Fortaleza`; paginação 15/100; limite de login 5 por 60 s; `app.timezone` = `UTC`.

## Verificações não destrutivas

1. `php -l` em todos os arquivos novos e alterados; `sail pint --test` passou.
2. SQL das três migrations gerado com `DB::pretend()` (apenas captura; **nada enviado ao banco**): confirmou as tabelas, as `CHECK`, as FKs `on delete restrict`, a extensão, a `EXCLUDE`, os três índices e `timestamp(6) with time zone` nas colunas de data. Primeira geração mostrou `timestamp(0)`; ajustado para precisão 6 (`timestamptz` do data-model) e regenerado.
3. Instâncias em memória (`make()`, sem persistir): `User` com `role` como Enum, e-mail em minúsculas, `password` oculto e `createToken` disponível; `Space` com `08:00`/`18:00`; as quatro situações de `Reservation` com janelas e `status` corretos; relações `HasMany`/`BelongsTo`; configuração carregada.
4. Os bancos `reserva_facil` e `reserva_facil_test` permaneceram com 0 tabelas.

## Dependência da T037

A verificação real das restrições (`\d reservations`, a `EXCLUDE`, o bloqueio de sobreposição e a extensão) exige executar as migrations; fica para a T037, em `reserva_facil`, após a sua revisão. A migração de `reserva_facil_test` ocorre só pela suíte, depois da guarda.

---

## Incompatibilidade de persistência de timestamps (identificada antes da T037)

**Causa.** O `$dateFormat` padrão do Eloquent é `Y-m-d H:i:s` (sem offset e sem microssegundos). Um `Carbon` `2026-12-18T09:00:00-03:00` era gravado como `2026-12-18 09:00:00`; o PostgreSQL (sessão em UTC) interpretava como 09:00Z, em vez de 12:00Z. As colunas `timestamptz(6)` do esquema estavam corretas.

**Consequências.** Erro de 3 h nos instantes de reserva (quebra de RN de sobreposição/antecedência/cancelamento) e perda dos microssegundos de `created_at`/`updated_at`.

**Solução aprovada e aplicada.**
1. `protected $dateFormat = 'Y-m-d H:i:s.uP';` em `User`, `Space` e `Reservation`.
2. `'timezone' => 'UTC'` explícito na conexão `pgsql` (`config/database.php`).
3. Repositories normalizam para UTC (`->utc()`) antes de gravar.

**Limite descoberto na validação (vale para os Repositories).** O `$dateFormat` só afeta o Eloquent. Bindings do Query Builder (`DB::table()->insert/update/where` com `Carbon`) usam o formato da gramática (`Y-m-d H:i:s`): **perdem offset e microssegundos, mesmo após `->utc()`** (ver resultados abaixo). Regra para as tarefas futuras: em Query Builder/`where`/`update`, passar o instante já como **string `Y-m-d H:i:s.uP`** (ou `?::timestamptz` em SQL bruto) e, na R14, usar `clock_timestamp()` lido no próprio banco e reutilizado como binding em string com microssegundos.

## T037 — Migration em `reserva_facil` e validação de timestamps

- **Banco efetivo antes de migrar:** `current_database()` = `reserva_facil`; `app.timezone` = UTC; sessão PG em UTC; 0 tabelas; extensão `btree_gist` ausente.
- `migrate --pretend` listou apenas as 5 migrations previstas (e criou a tabela de controle `migrations`, comportamento do framework). Em seguida `sail artisan migrate` executou, em `reserva_facil`: `create_users_table`, `create_cache_table`, `create_spaces_table`, `create_reservations_table`, `create_personal_access_tokens_table`. Nenhum `migrate:fresh`/`db:wipe`; nenhum seeder.
- **Esquema verificado via `psql`** (detalhes em `schema-verification.md`): 7 tabelas (`users`, `spaces`, `reservations`, `personal_access_tokens`, `cache`, `cache_locks`, `migrations`); `btree_gist` 1.7; todas as colunas de data `timestamp(6) with time zone`; FKs `ON DELETE RESTRICT`; CHECKs; `reservations_no_overlap_exclude` (GiST, `space_id WITH =`, `tstzrange(starts_at, ends_at,'[)') WITH &&`, `WHERE status='confirmed'`); três índices de listagem.
- **Persistência de timestamps (Eloquent, `reserva_facil_test`, tabela temporária `timestamptz(6)` dentro de transação revertida; a base de testes continua sem tabelas):**

  | Verificação | Resultado |
  |---|---|
  | `09:00:00.123456-03:00` gravado pelo Eloquent | armazenado `12:00:00.123456` UTC |
  | string `2026-12-18T10:00:00-03:00` em `ends_at` | armazenado `13:00:00` UTC |
  | leitura pelo Eloquent | `12:00:00.123456+00:00`; igual ao instante `12:00:00.123456Z` |
  | microssegundos | preservados em `starts_at` (123456) e em `created_at` |
  | timezone da conexão efetiva | `UTC` |
  | Query Builder com `Carbon` `-03:00` | armazenado `09:00:00.000000` (**incorreto**) |
  | Query Builder com `Carbon->utc()` | `12:00:00.000000` (offset ok, **microssegundos perdidos**) |

- Após o `ROLLBACK`: `reserva_facil_test` com 0 tabelas, tabela temporária inexistente, nível de transação 0; nenhum registro de demonstração em nenhum banco.

---

## T038–T043 — Utilitários, formato de erro, middleware admin e esqueleto de rotas

- **T038** `app/Support/BusinessClock.php` (sem acesso a dados; deriva tudo de `Carbon::now()`, mockável com `setTestNow`): `now()`, `toLocal`, `toUtc`, `ceilToMinute`, `localDate`, `localTime`, `today`, `dayBounds` (`[00:00, 24:00)` local em UTC) e `atLocal`.
- **T039** `tests/Unit/BusinessClockTest.php`: 12 testes em português (10:15:30→10:16:00; 10:15:00 mantido; fração de segundo; offsets `Z`, `-03:00`, `+00:00`, `+02:00` → 10:00 local; UTC; virada de UTC; limites do dia; hoje com `setTestNow`) — verdes.
- **T040** `app/Exceptions/Domain/DomainException.php` (abstrata: status + `code`) e `app/Exceptions/ApiErrorRenderer.php` registrado em `bootstrap/app.php`. Formato `{message, code, errors?}` para `api/*`: 401 `unauthenticated`, 403 `forbidden`, 404 `not_found`, 405 `method_not_allowed`, 422 `validation_failed` (com `errors`), 429 `too_many_attempts` (preserva `Retry-After`), exceção de domínio (status/code próprios), qualquer outra → 500 `server_error` genérico. Sem `trace`/`exception`/SQL, também com `APP_DEBUG=true`. O renderizador ficou em classe própria porque o Pint exige `use Throwable;`, que gera *warning* de PHP em arquivo sem namespace (`bootstrap/app.php`).
- **T041** `tests/Feature/Infra/FormatoDeErroTest.php`: 15 casos (cada status com `APP_DEBUG` desligado e ligado), usando rotas registradas no próprio teste; sem banco (grupo `Infra` sem `RefreshDatabase`) — verdes.
- **T042** `app/Http/Middleware/EnsureUserIsAdmin.php` (403 → `forbidden` via renderizador) e alias `admin` em `bootstrap/app.php`. Verificação ad hoc em memória: admin 200; usuário comum e ausência de usuário → 403. O teste de HTTP completo fica nos testes das histórias.
- **T043** `routes/api.php` sem prefixo `api`, com grupos (públicas, `auth:sanctum`, `admin` aninhado) vazios; a rota de exemplo `GET api/user` foi removida. `route:list` mostra **zero** rotas de negócio e apenas as auxiliares: `up`, `sanctum/csrf-cookie`, `storage/{path}` (GET/PUT), `api/documentation`, `docs`, `docs/asset/{asset}`, `api/oauth2-callback`. `whereNumber` será aplicado nas rotas de cada história (nenhuma rota com parâmetro existe ainda); sem *route-model binding*.

### Banco e testes
- A suíte (`sail pest`) só roda após a guarda: `reserva_facil_test` confirmado antes do `RefreshDatabase`. Primeira execução migrou `reserva_facil_test` (5 migrations, 7 tabelas, como previsto na T029/T037). `reserva_facil` (desenvolvimento) permanece com 5 migrations e **0 linhas** em `users`.
- Timestamps: nenhum Repository foi criado nesta fase; a regra de enviar instantes como string `Y-m-d H:i:s.uP` (cast `?::timestamptz` não recupera o que o binding perdeu) segue registrada acima para as tarefas dos Repositories.
- `sail pest`: **39 testes, 167 asserções, verdes** (12 guarda + 12 `BusinessClock` + 15 formato de erro). `sail pint --test`: verde.

---

## Ajustes do Code Review (T038–T043) — antes da aprovação do Checkpoint 3

1. **401 sem `Accept: application/json` (defeito confirmado).** Sem o cabeçalho e sem rota `login`, o `auth:sanctum` tentava redirecionar e a requisição terminava em **500** (`Route [login] not defined`). Correção em `bootstrap/app.php`: `$middleware->redirectGuestsTo(fn () => null)` (nenhuma rota de login fictícia). Agora responde 401 `{message, code: unauthenticated}`, sem `Location`. Teste: *responde 401 em JSON mesmo sem o cabeçalho Accept e sem rota de login*.
2. **Cabeçalhos encaminhados sem diferenciar maiúsculas/minúsculas.** `ApiErrorRenderer` filtra por `strtolower(nome)` contra `retry-after`, `x-ratelimit-limit`, `x-ratelimit-remaining`, `x-ratelimit-reset` e `allow`, preservando a grafia original. Novos testes: 405 com `method_not_allowed` e `Allow`; 429 com `Retry-After` > 0, `X-RateLimit-Limit`=1, `X-RateLimit-Remaining`=0 e `X-RateLimit-Reset`.
3. **`EnsureUserIsAdmin` + `auth:sanctum`** (rota exclusiva do teste, `Sanctum::actingAs`): não autenticado 401; usuário comum 403 `forbidden`; administrador 200.
4. **`semVazamento`** verifica `trace`, `exception`, `file` e `line` individualmente (uma asserção por chave).
5. **`routes/api.php`:** o comentário das rotas públicas cita apenas cadastro e login; sem menção a `spaces (read)`.
6. **Resultados:** `sail pest` completo = **45 testes, 192 asserções, verdes** (12 guarda + 12 `BusinessClock` + 21 formato de erro/admin). `sail pint --test` = verde. `route:list`: sem `api/user`; só as rotas auxiliares. Nenhuma dependência instalada, nenhuma funcionalidade adicional.
