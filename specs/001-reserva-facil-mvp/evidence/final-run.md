# Evidência — Fase 17 / T160: execução final sequencial

Executada em 2026-12-18, em série (um comando por vez, nunca em paralelo, pois os testes compartilham `reserva_facil_test`), na ordem prevista. Saídas reais.

| # | Comando | Resultado |
|---|---|---|
| 1 | `sail pint --test` | `{"tool":"pint","result":"passed"}` |
| 2 | `sail artisan l5-swagger:generate` | "Regenerating docs default"; `storage/api-docs/api-docs.json` gerado (ignorado pelo Git) |
| 3 | `sail artisan test` (Unit, Feature, Arch, Meta, Concurrency e Docs) | **720 passed, 3055 asserções** (reexecução após a correção do NUL; a primeira rodada da fase teve 719 / 3051, 82,45 s) (≈ 86 s de relógio) |
| 4 | `sail artisan test --group=concurrency` | **27 passed, 290 asserções**, 28,98 s |

Linha de base da fase (719 / 3051) reproduzida sem diferença; após a correção do NUL (+1 teste, +4 asserções) o total é **720 / 3055** (`Pint` OK, OpenAPI regenerado). Não houve falha, instabilidade nem retry.

## Versões efetivas (T160)

| Componente | Versão |
|---|---|
| PHP | 8.5.14 (NTS), via Sail |
| PostgreSQL | 17 (psql 17.12; imagem `postgres:17-alpine`) |
| `laravel/framework` | 13.48.0 |
| `laravel/sanctum` | 4.5.0 |
| `pestphp/pest` | 5.4.0 |
| `pestphp/pest-plugin-laravel` | 5.0.1 |
| `laravel/pint` | 1.33.0 |
| `darkaonline/l5-swagger` | 12.0.1 (swagger-php 7.15.0, Swagger UI 5.36.0) |
| `laravel/sail` | 1.72.0 |
| `laravel/tinker` | 3.2.0 |
| `laravel/pail` | 1.3.0 |
| `nunomaduro/collision` | 8.9.6 |
| `mockery/mockery` | 1.6.15 |
| `fakerphp/faker` | 1.24.1 |

(`composer show --direct`; o `composer.lock` não foi alterado nesta fase.)

## Observação
Esta execução é **local** (Sail). A execução remota da CI **foi realizada depois, com sucesso** (2026-12-18, PR #1; ver `ci.md` §5); no momento desta rodada local ela ainda não havia ocorrido.
