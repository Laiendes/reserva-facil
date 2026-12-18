# Evidência — Fase 16: pipeline de CI (T156–T159)

## EXECUÇÃO REMOTA DA CI: **REALIZADA COM SUCESSO (2026-12-18, registrada após a Fase 17)**

Execução remota confirmada pelo responsável (T159): repositório https://github.com/Laiendes/reserva-facil, Pull Request #1, evento `pull_request`, commit `36f9bbd`, status **succeeded**, PHP 8.5, PostgreSQL 17, Pint aprovado, OpenAPI gerado e validado, **720 testes / 3055 asserções**, testes em 41 s, job total 1 min 11 s, sem conflito com `main`. Evidência: https://github.com/Laiendes/reserva-facil/actions/runs/50366186300/job/155380823179?pr=1
Origem do dado: informado e confirmado pelo responsável; não consultei o GitHub a partir desta sessão. Workflow, código e testes não foram alterados por este registro.

> **Registro histórico (Fase 16), preservado abaixo:** à época, o workflow **nunca havia sido executado no GitHub Actions** e apenas a validação de sintaxe e a reprodução local existiam. Esse texto descreve o estado da Fase 16 e foi superado pela execução remota acima.

O workflow **nunca foi executado no GitHub Actions**. Nada foi publicado nem enviado (sem commit e sem push desta fase). **Não se declara que a CI remota passou**: o que consta abaixo é validação de sintaxe e uma **reprodução local** dos mesmos passos. A T159 permanece condicionada à autorização expressa do responsável para publicar (seção 5).

## 1. Workflow (T156)

Arquivo: `.github/workflows/ci.yml`.

| Requisito | Implementação |
|---|---|
| Gatilhos | `pull_request` e `push` em `main` |
| Permissões | `permissions: contents: read` |
| Execução | um job, `ubuntu-24.04`, passos em série (sem paralelismo), `timeout-minutes: 30` |
| PostgreSQL | serviço `postgres:17-alpine`, `POSTGRES_DB=reserva_facil_test`, `healthcheck` com `pg_isready` (5 s, 12 tentativas) |
| Banco de testes | exatamente `reserva_facil_test` (`DB_DATABASE`), como exige a guarda do `TestCase` |
| Credenciais | usuário e senha **descartáveis, literais no workflow**, válidos só no contêiner efêmero do serviço; sem `secrets` e nenhuma credencial de produção; iguais no serviço e em `env` do job |
| Variáveis `DB_*` | `APP_ENV=testing`, `DB_CONNECTION=pgsql`, `DB_HOST=127.0.0.1`, `DB_PORT=5432`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` em `env` do **job** (todos os passos). Os processos filhos da concorrência recebem do pai a conexão efetiva (`ConcurrentRunner::ambienteDosFilhos`), portanto herdam estes valores |
| PHP | `setup-php`, PHP `8.5`, extensões `pdo_pgsql, pgsql, mbstring, intl`, `composer:v2`, sem cobertura |
| Dependências | `composer install --no-interaction --no-progress --prefer-dist` (pelo `composer.lock`; sem `update`, sem `--ignore-platform-reqs`) |
| `.env` | `cp .env.example .env` + `php artisan key:generate`; as variáveis `DB_*` reais do job prevalecem sobre o `.env` |

Ordem das verificações:

1. `./vendor/bin/pint --test`
2. `php artisan l5-swagger:generate` (recria `storage/api-docs/`, ignorado pelo Git)
3. Verificação do JSON gerado: arquivo existe, JSON válido (`JSON_THROW_ON_ERROR`), contém `openapi` e `paths` e **exatamente 14 operações**
4. `./vendor/bin/pest` (suítes Unit, Feature, Arch, Meta e Concurrency do `phpunit.xml`, que inclui os testes Docs de `tests/Feature/Docs`), em série, sem `--parallel`

A geração vem antes da suíte porque `CoberturaOpenApiTest` lê `storage/api-docs/api-docs.json`. Não há SQLite em nenhum passo.

## 2. Versões das ações (T157)

Fixadas por **SHA de commit completo** (com a versão em comentário). Os SHAs foram obtidos na API oficial do GitHub (`git/ref/tags/<tag>`, com desreferência de tag anotada) em 2026-12-18, e as versões eram as últimas releases publicadas de cada repositório; nenhum SHA foi inventado.

| Ação | Versão | SHA do commit | Runtime declarado na `action.yml` |
|---|---|---|---|
| `actions/checkout` | v7.0.1 | `3d3c42e5aac5ba805825da76410c181273ba90b1` | node24 |
| `shivammathur/setup-php` | 2.41.0 | `c91f2a269170e088f7ac26baf75b2ed61772ce8a` | node24 |

O README da versão 2.41.0 do `setup-php` lista PHP 8.5 entre as versões suportadas. Imagem do serviço: `postgres:17-alpine` (fixada por tag major, como no planejamento). Sem outras ações de terceiros.

## 3. Validação local (T158)

### 3.1 Sintaxe e estrutura do YAML
- `yaml.safe_load` (PyYAML 6.0.1) analisou o arquivo sem erro. Conferido programaticamente: gatilhos, `permissions`, imagem e `healthcheck` do serviço, variáveis `DB_*`, os 8 passos e a ordem Pint → OpenAPI → verificação do JSON → Pest.
- **Não** foi possível executar o `actionlint`: a tentativa de baixar a imagem `rhysd/actionlint` foi negada pelo controle de permissões do ambiente e **não foi repetida**; portanto não há validação por linter específico de GitHub Actions (expressões, chaves de passo e contextos permitidos foram revistos manualmente).

### 3.2 Reprodução dos passos (resultado real)
Os comandos dos passos `run:` foram **extraídos do próprio `ci.yml`** e executados, em ordem, em uma cópia limpa do repositório (arquivos versionados e não ignorados, **sem** `vendor/`, `.env` e `storage/api-docs/`), com as mesmas variáveis `DB_*` do job (único ajuste: `DB_HOST` apontando para o contêiner do banco), contra um **PostgreSQL 17 Alpine novo e descartável** (`postgres:17-alpine`, banco `reserva_facil_test`, credenciais da CI), iniciado em rede própria e removido ao final. O PHP foi o do contêiner do Sail (PHP 8.5.14, `pdo_pgsql`, `pgsql`, `mbstring`, `intl`).

| Passo | Resultado |
|---|---|
| `composer install` | "Installing dependencies from lock file"; **133 instalações, 0 atualizações, 0 remoções**; `composer.lock` **idêntico** ao do repositório (comparado byte a byte) |
| `.env` + `key:generate` | ok |
| 1. `pint --test` | aprovado |
| 2. `l5-swagger:generate` | "Regenerating docs default" |
| 3. Verificação do JSON | "OpenAPI valido: 14 operacoes" |
| 4. `pest` | **719 passed (3051 asserções)**, 98 s, incluindo Concurrency e Docs, em série |
| Saída do processo | código 0; a senha descartável não aparece no log |

Guardas de isolamento preservadas: o banco foi `reserva_facil_test` (a guarda do `TestCase`, a do `ConcurrentRunner` e a do processo filho passaram); nada foi executado contra o banco do Sail nem contra outro projeto. Nenhuma dependência do projeto foi instalada ou alterada, e o contêiner e a rede temporários foram removidos.

### 3.3 Diferenças entre a reprodução local e o GitHub Actions real
- **Runner:** local, contêiner do Sail (PHP 8.5.14, Ubuntu do Sail, composer 2.11.4); real, `ubuntu-24.04` com PHP instalado pelo `setup-php` (extensões do conjunto indicado e padrão do `setup-php`; extensões a mais do contêiner do Sail, como `pcntl`, podem não existir no runner).
- **Rede do banco:** local, rede Docker própria e `DB_HOST` = nome do contêiner; real, `127.0.0.1:5432` publicado pelo serviço.
- **Ações:** `actions/checkout` e `shivammathur/setup-php` **não foram executadas** localmente (a cópia limpa do repositório e o PHP do Sail as substituíram); portanto a resolução dos SHAs, o `setup-php` com PHP 8.5 e o cache/`composer` do runner não foram exercitados.
- **Contexto Git:** o checkout real traz o histórico do evento (`pull_request`/`push`); a cópia local não tem `.git`. Nenhum teste depende do Git.
- **Tempo e recursos:** o runner real tem recursos diferentes; os testes de concorrência são probabilísticos (ver `concurrency.md`) e podem apresentar tempos distintos.
- **Instalação de dependências:** o `composer install` baixou os pacotes de verdade (mesma origem), mas sem o cache do runner.

## 4. Arquivos
- Criados: `.github/workflows/ci.yml`, `specs/001-reserva-facil-mvp/evidence/ci.md`.
- Modificado: `specs/001-reserva-facil-mvp/tasks.md` (marcações).
- Nenhum código de produção, teste, migration, contrato ou dependência foi alterado.

## 5. T159 — execução remota

**Concluída em 2026-12-18 (após o Checkpoint 17), por autorização expressa do responsável.** Resultado real (confirmado pelo responsável): PR #1 em https://github.com/Laiendes/reserva-facil, evento `pull_request`, commit `36f9bbd`, **succeeded**; PHP 8.5; PostgreSQL 17; Pint aprovado; OpenAPI gerado e validado; **720 testes aprovados, 3055 asserções** (41 s); job total 1 min 11 s; sem conflito com `main`. Link da execução: https://github.com/Laiendes/reserva-facil/actions/runs/50366186300/job/155380823179?pr=1

*Registro histórico da Fase 16 (superado):* "Não realizada. Não houve publicação, push nem execução no GitHub." — a CI remota constava como não realizada até esta execução.
