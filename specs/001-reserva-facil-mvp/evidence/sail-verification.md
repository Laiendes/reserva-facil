# Evidência T018–T022 — Sail, PostgreSQL 17 e banco de testes

**Data**: 2026-12-18 · **Resultado: APROVADO** · Nenhuma migration executada. Nenhuma credencial é exibida ou registrada: usuário, banco e senha vêm do `.env` local (ignorado pelo Git); `compose.yaml` não contém senha.

## T018 — Sail

`composer require laravel/sail --dev` → `laravel/sail` ^1.72 (v1.72.0). `php artisan sail:install --with=pgsql` gerou `compose.yaml` somente com `laravel.test` e `pgsql` (sem Redis, Mailpit ou outros). O comando ficou aguardando uma pergunta interativa após gravar os arquivos; foi interrompido (processo iniciado por mim) e o resultado inspecionado. O instalador também alterou `phpunit.xml` (removeu a conexão SQLite e definiu `DB_DATABASE=testing`); essa alteração **foi revertida** (`git checkout -- phpunit.xml`), pois o ambiente de teste é configurado na T027.

## T019 — `compose.yaml` ajustado

| Item | Esqueleto gerado | Ajustado |
|---|---|---|
| Runtime | `runtimes/8.6`, imagem `sail-8.6/app` | `vendor/laravel/sail/runtimes/8.5`, imagem `sail-8.5/app` |
| PostgreSQL | `postgres:18-alpine` | `postgres:17-alpine` (tag fixa) |
| Senha | padrão embutido no arquivo | `${DB_PASSWORD:?…}` obrigatória, vinda do `.env`; sem valor padrão |
| `POSTGRES_DB/USER` | `DB_DATABASE`/`DB_USERNAME` | mantido |
| Volume | `/var/lib/postgresql` | `sail-pgsql:/var/lib/postgresql/data` (volume nomeado; layout do PG 17) |
| Init | `create-testing-database.sql` do Sail (cria `testing`) | `./docker/pgsql/create-test-database.sql` em `/docker-entrypoint-initdb.d/` |
| Portas | `APP_PORT` e `VITE_PORT` | `${APP_PORT:-80}` e `${FORWARD_DB_PORT:-5432}`; porta do Vite removida (sem frontend) |
| Dependência | `depends_on: pgsql` | `condition: service_healthy`; *healthcheck* com intervalo de 5 s e 10 tentativas |

Verificação: `grep` por senha/secret no `compose.yaml` só encontra as referências `${DB_PASSWORD:?…}`; `docker compose config -q` válido.

## T020 — Script de inicialização

`docker/pgsql/create-test-database.sql` cria `reserva_facil_test` apenas se não existir; não toca em `reserva_facil`.

## T021 — Ambiente no ar

`./vendor/bin/sail up -d` (build da imagem `sail-8.5/app`). Projeto Compose `reserva-facil`; recursos criados: contêineres `reserva-facil-laravel.test-1` e `reserva-facil-pgsql-1`, volume `reserva-facil_sail-pgsql`, rede `reserva-facil_sail`. Contêineres, volumes e redes de outros projetos não foram tocados.

| Verificação | Resultado |
|---|---|
| `sail ps` | `pgsql` Up (**healthy**), `laravel.test` Up; portas 80 e 5432 publicadas |
| `sail php -v` | PHP 8.5.14 (NTS) |
| `sail artisan --version` | Laravel Framework 13.48.0 |
| Servidor PostgreSQL | 17.12 |
| Credenciais do `.env` × serviço `pgsql` | Coincidem: a aplicação (contêiner `laravel.test`, host `pgsql`, autenticação por rede) conectou como `sail` ao banco `reserva_facil` com a senha do `.env` |
| Migrations | Nenhuma executada: `reserva_facil` tem **0** tabelas |

## T022 — Banco de testes

O volume não existia antes; o *script* da T020 criou `reserva_facil_test` na primeira inicialização, portanto o `CREATE DATABASE` manual **não** foi necessário.

- Bancos (`pg_database`, sem *templates*): `postgres`, `reserva_facil`, `reserva_facil_test`.
- A aplicação conectou a `reserva_facil_test` com o mesmo usuário e senha locais (usuário `sail`, PostgreSQL 17.12).
- `CREATE EXTENSION IF NOT EXISTS btree_gist` é **permitido** (btree_gist 1.7), verificado dentro de uma transação revertida: depois do `ROLLBACK` a extensão não ficou instalada no banco de testes, que segue com 0 tabelas.
