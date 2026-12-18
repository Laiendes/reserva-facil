# Evidência T004 — Compatibilidade Pest 5 × Laravel × PHP 8.5

**Verificação**: 2026-12-18, por metadados (`composer show -a`; nada instalado). PHP do host: 8.5.14.

| Pacote | Versão mais recente | Requisito de PHP | Requisitos relevantes |
|---|---|---|---|
| `pestphp/pest` | v5.4.0 (série `^5.0` disponível) | `^8.4` | `phpunit/phpunit ^13.4.7`, `pestphp/pest-plugin ^5.0.0`, `pest-plugin-arch ^5.0.0` |
| `pestphp/pest-plugin-laravel` | v5.0.1 (série `^5.0` disponível) | `^8.4` | `laravel/framework ^13.23.0`, `pestphp/pest ^5.0.1` |

- Com PHP 8.5.14, `^8.4` é satisfeito.
- O plugin exige `laravel/framework ^13.23.0`: confirma o piso ≥ 13.23 do plano; framework 13.48.0 está disponível (T003).
- O `phpunit/phpunit ^13.4.7` exigido pelo Pest 5 implica remover o `phpunit/phpunit` direto do esqueleto (T024 já prevê o uso de `--with-all-dependencies`).

**Decisão**: sem bloqueio. Instalar `pestphp/pest:^5.0` e `pestphp/pest-plugin-laravel:^5.0` na T024.
