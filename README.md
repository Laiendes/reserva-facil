# ReservaFácil

API REST para gestão de espaços compartilhados e reservas, desenvolvida por **Laiendes Santana** como projeto de portfólio e demonstração de **Spec Driven Development — Spec First** (GitHub Spec Kit + Claude Code).

Pessoas encontram horários disponíveis, reservam e cancelam as próprias reservas; administradores gerenciam espaços e consultam agendamentos. **Reservas confirmadas do mesmo espaço nunca se sobrepõem, mesmo sob concorrência** (intervalos `[início, fim)`; reservas adjacentes são permitidas).

## Estado do projeto

Implementação concluída no escopo do MVP (9 histórias de usuário, 42 critérios de aceite, 14 regras de negócio, 14 operações de negócio), sujeita à revisão final do responsável. Resultados reais da última validação (2026-12-18, Sail): **720 testes aprovados (3055 asserções)**, Pint aprovado, documentação OpenAPI gerada com as 14 operações. Detalhes e ressalvas em [`specs/001-reserva-facil-mvp/evidence/`](specs/001-reserva-facil-mvp/evidence/) (em especial `final-run.md`, `conformance-report.md` e `final-checklist.md`).

**Ressalvas importantes:** a **CI no GitHub Actions foi executada remotamente com sucesso em 2026-12-18** (PR #1, commit `36f9bbd`, PHP 8.5, PostgreSQL 17, 720 testes / 3055 asserções; ver `evidence/ci.md`). A verificação interativa da Swagger UI foi feita parcialmente pelo responsável (aprovação com ressalva); o fluxo completo foi comprovado por chamadas HTTP automatizadas.

## Stack (versões efetivamente instaladas)

| Componente | Versão |
|---|---|
| PHP / Laravel | 8.5.14 / 13.48.0 |
| PostgreSQL | 17 (`postgres:17-alpine`) |
| Autenticação | Laravel Sanctum 4.5.0 (tokens Bearer) |
| Testes | Pest 5.4.0 + plugin Laravel 5.0.1 |
| Formatação | Laravel Pint 1.33.0 |
| Documentação | L5-Swagger 12.0.1 (OpenAPI 3.0.3 / Swagger UI) |
| Ambiente | Docker Compose via Laravel Sail 1.72.0 (PHP 8.5 + PostgreSQL) |
| CI | GitHub Actions (`.github/workflows/ci.yml`) |

Sem frontend, Redis ou outros serviços. Arquitetura: `Rota → Middleware → Form Request → Controller → Service → Repository → PostgreSQL → API Resource`; somente os Repositories acessam dados.

## Pré-requisitos

- WSL2 com Ubuntu (ou Linux/macOS), Git, Docker com Compose.
- PHP 8.5 e Composer 2 no host (para o primeiro `composer install`). Não use `--ignore-platform-reqs`.

## Instalação

```bash
git clone <url-do-repositório> reserva-facil && cd reserva-facil
composer install                  # respeita o composer.lock
cp .env.example .env
php artisan key:generate
```

Edite o `.env` **local** (nunca versionado) e defina uma senha própria em `DB_PASSWORD` (o `compose.yaml` exige a variável). Crie também o `.env.testing` local **a partir do `.env`** (`cp .env .env.testing`), preservando a `APP_KEY` e as demais configurações necessárias (`DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD` etc.), e então altere apenas **`APP_ENV=testing`** e **`DB_DATABASE=reserva_facil_test`**. O `.env.testing` não é versionado.

```bash
./vendor/bin/sail up -d
./vendor/bin/sail artisan migrate
```

O banco de testes `reserva_facil_test` é criado automaticamente na primeira inicialização do volume (`docker/pgsql/create-test-database.sql`). Se o volume já existia, crie-o uma única vez:

```bash
docker compose exec pgsql psql -U <DB_USERNAME> -d postgres -c 'CREATE DATABASE reserva_facil_test;'
```

Nunca execute `migrate:fresh` no banco de desenvolvimento ou de demonstração.

### Administrador inicial

Não há cadastro público de administrador nem seeder com credenciais. Crie o administrador localmente, com a senha lida por **prompt oculto**:

```bash
./vendor/bin/sail artisan reservafacil:create-admin admin@example.test --name="Administrador"
```

(Modo não interativo: defina `ADMIN_PASSWORD` no ambiente; a senha nunca é argumento de linha de comando.)

## Uso e documentação interativa

- Base da API: `http://localhost/api`. O servidor declarado no OpenAPI usa a porta padrão **80** (`http://localhost/api`); a porta publicada pelo Sail é configurável por `APP_PORT`, e, se for alterada, use o host/porta correspondentes (ex.: `http://localhost:8080/api`) ao chamar a API fora do Swagger UI.
- Documentação interativa (Swagger UI): **http://localhost/api/documentation**; gere-a com `./vendor/bin/sail artisan l5-swagger:generate` (o arquivo `storage/api-docs/api-docs.json` não é versionado). A UI só é registrada em `APP_ENV=local`/`testing`; `L5_SWAGGER_UI_ENABLED=true|false` sobrescreve o padrão.
- Use **Authorize** com o token Bearer obtido em `POST /api/login`. Instantes usam ISO 8601 com offset (ex.: `2027-01-20T10:00:00-03:00`); o fuso de negócio é `America/Fortaleza`.
- O contrato aprovado está em [`specs/001-reserva-facil-mvp/contracts/openapi.yaml`](specs/001-reserva-facil-mvp/contracts/openapi.yaml); o roteiro de demonstração, em [`quickstart.md`](specs/001-reserva-facil-mvp/quickstart.md) §5.

| Método e rota | História |
|---|---|
| POST `/api/register`, POST `/api/login` (públicas) | US-01, US-02 |
| GET `/api/me`, POST `/api/logout` | US-02 |
| GET/POST `/api/spaces`, GET/PATCH `/api/spaces/{space}` | US-03, US-04 |
| GET `/api/spaces/{space}/availability?date=YYYY-MM-DD` | US-05 |
| POST/GET `/api/reservations`, GET `/api/reservations/{reservation}` | US-06, US-07 |
| PATCH `/api/reservations/{reservation}/cancel` | US-08 |
| GET `/api/admin/reservations` | US-09 |

## Testes e qualidade

Os testes usam **exclusivamente o PostgreSQL `reserva_facil_test`** (a guarda do `TestCase` recusa qualquer outro banco) e devem rodar **em série**, pois compartilham esse banco.

```bash
./vendor/bin/sail pint --test
./vendor/bin/sail artisan l5-swagger:generate     # antes da suíte: os testes de documentação leem o JSON gerado
./vendor/bin/sail artisan test                    # Unit, Feature, Arch, Meta, Docs e Concurrency
./vendor/bin/sail artisan test --group=concurrency   # apenas a concorrência real (processos independentes)
```

A concorrência é provada com processos PHP independentes, cada um com a sua conexão, pela pilha HTTP completa, mais a Exclusion Constraint do PostgreSQL (`reservations_no_overlap_exclude`) como proteção final. Os testes de concorrência truncam as tabelas do banco de testes; nunca os aponte para outro banco.

## Integração contínua

`.github/workflows/ci.yml` (PostgreSQL 17, PHP 8.5, `composer install` pelo lockfile; ordem: Pint, geração OpenAPI, Pest completo; credenciais descartáveis do próprio workflow). **Não foi executada no GitHub**; foi validada localmente (ver `evidence/ci.md`).

## Documentação do processo (Spec First)

| Arquivo | Finalidade |
|---|---|
| [docs/sdd/SPECIFICATION.md](docs/sdd/SPECIFICATION.md) | Especificação de origem (histórias, critérios CA, regras RN) |
| [docs/sdd/CONSTITUTION.md](docs/sdd/CONSTITUTION.md) e [.specify/memory/constitution.md](.specify/memory/constitution.md) | Princípios e convenções |
| [docs/sdd/SDD_GUIDE.md](docs/sdd/SDD_GUIDE.md) | Guia do fluxo SDD |
| [specs/001-reserva-facil-mvp/](specs/001-reserva-facil-mvp/) | `spec.md`, `plan.md`, `research.md`, `data-model.md`, `contracts/`, `tasks.md` e `evidence/` |

Fora do escopo do MVP: pagamentos, recorrência, lista de espera, notificações, integrações externas, frontend, exclusão definitiva, edição/reagendamento de reserva, recuperação de senha, refresh tokens e relatórios.

Este repositório não contém credenciais nem dados privados de terceiros; todos os exemplos são fictícios.
