# Evidência T007 — Resumo de versões e decisões (Fase 1)

**Data**: 2026-12-18 · **Bloqueios: nenhum** · Consolida `environment.md`, `repository-baseline.md`, `compat-laravel.md`, `compat-pest.md`, `compat-packages.md` e `compat-ci.md`.

## Ambiente do host

| Item | Versão |
|---|---|
| Sistema | Ubuntu 24.04.5 LTS (WSL 2) |
| PHP | 8.5.14 (com `pdo_pgsql`, `pgsql`, `mbstring`, `intl`, `xml`, `curl`, `zip`) |
| Composer | 2.11.4 |
| Docker / Compose | 29.7.2 / v5.4.0 (Engine acessível sem `sudo`) |
| git / curl / python3 | 2.43.0 / 8.5.0 / 3.12.3 |

## Decisão por pacote

| Pacote | Versão candidata | PHP exigido | Decisão |
|---|---|---|---|
| `laravel/laravel` | v13.11.0 | `^8.3` | Usar (T008–T010) |
| `laravel/framework` | 13.48.0 (piso ≥ 13.23) | `^8.3` | Usar |
| `pestphp/pest` | v5.4.0 (`^5.0`) | `^8.4` | Usar (T024) |
| `pestphp/pest-plugin-laravel` | v5.0.1 (`^5.0`) | `^8.4` | Usar (T024); exige framework `^13.23.0` |
| `darkaonline/l5-swagger` | 12.0.1 (`^12.0`) | `^8.3` | Usar (T026); traz `zircote/swagger-php` 7.15.0 |
| `laravel/sanctum` | v4.5.0 | `^8.2` | Usar via `install:api` (T023) |
| `laravel/pint` | v1.33.0 | `^8.3.0` | Usar (T025) |
| `laravel/sail` | v1.72.0 (runtime `8.5` existe) | `^8.2` | Usar (T019 em diante) |
| `postgres:17-alpine` | manifesto disponível (inclui linux/amd64) | — | Usar |
| `shivammathur/setup-php` | 2.41.0 (PHP 8.5 documentado) | — | Candidata; SHAs na T157 |
| `actions/checkout` | v7.0.1 | — | Candidata; SHAs na T157 |

## Pontos de atenção (não são bloqueios)

1. O `pest-plugin-laravel` exige `laravel/framework ^13.23.0`, acima do piso `^13.17` do esqueleto; o *resolver* atenderá ao escolher 13.48.0.
2. O Pest 5 exige `phpunit/phpunit ^13.4.7`: remover o PHPUnit direto do esqueleto (T024).
3. Nenhum SHA de ação foi inventado; a fixação ocorre na T157.

## Conclusão para o Checkpoint 1

Todos os requisitos do plano (PHP 8.5, Laravel 13 ≥ 13.23, Pest 5, L5-Swagger 12, Sanctum, Pint, Sail 8.5, PostgreSQL 17) são compatíveis entre si. Nenhuma incompatibilidade foi encontrada. Nenhuma dependência foi instalada.
