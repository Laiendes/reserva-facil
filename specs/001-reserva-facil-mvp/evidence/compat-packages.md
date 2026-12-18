# Evidência T005 — Compatibilidade dos demais pacotes

**Verificação**: 2026-12-18, por metadados (`composer show -a` e API pública do GitHub; nada instalado). PHP do host: 8.5.14.

| Pacote | Versão mais recente | Requisito de PHP | Requisitos relevantes | Compatível |
|---|---|---|---|---|
| `darkaonline/l5-swagger` | 12.0.1 (série `^12.0`) | `^8.3` | `laravel/framework ^13.0 \|\| ^12.1`, `zircote/swagger-php ^7.5`, `swagger-api/swagger-ui ^5.29`, `symfony/yaml ^7.2 \|\| ^8.0` | Sim |
| `zircote/swagger-php` (exigido pelo L5-Swagger) | 7.15.0 | `>=8.2` | `symfony/console ^5.4 \|\| ^6.4 \|\| ^7.0 \|\| ^8.0`, `nikic/php-parser ^5.0` | Sim |
| `laravel/sanctum` (via `install:api`) | v4.5.0 | `^8.2` | `illuminate/* ^12.0 \|\| ^13.0` | Sim |
| `laravel/pint` | v1.33.0 | `^8.3.0` | — | Sim |
| `laravel/sail` | v1.72.0 | `^8.2` | `illuminate/* ^12.0 \|\| ^13.0`, `symfony/yaml ^7.0 \|\| ^8.0` | Sim |

**Runtime do Sail**: o repositório `laravel/sail` (tag mais recente v1.72.0) contém o diretório `runtimes/` com `8.0`, `8.1`, `8.2`, `8.3`, `8.4`, **`8.5`** e `8.6`. O runtime `8.5` existe e será usado.

**Decisão**: sem bloqueio. L5-Swagger `^12.0` é compatível com Laravel 13. Sanctum, Pint e Sail já acompanham o esqueleto ou são tratados nas T023, T025 e T026.
