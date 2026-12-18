# Evidência T003 — Compatibilidade Laravel × PHP 8.5

**Verificação**: 2026-12-18, por metadados (`composer show -a`, executado fora do repositório; nada instalado). PHP do host: 8.5.14.

| Pacote | Versão mais recente 13.x | Requisito de PHP | Outros requisitos relevantes | Compatível com PHP 8.5 |
|---|---|---|---|---|
| `laravel/laravel` (esqueleto) | v13.11.0 | `^8.3` | `laravel/framework ^13.17` | Sim |
| `laravel/framework` | v13.48.0 | `^8.3` | — | Sim |

- `^8.3` admite 8.3, 8.4 e 8.5 (nenhum limite superior).
- O framework ≥ 13.23 exigido pelo plano (e pelo `pest-plugin-laravel`, ver T004) está disponível: o *resolver* escolherá a versão mais recente 13.x (hoje 13.48.0), acima do piso 13.17 do esqueleto.
- Versão candidata a instalar na Fase 2: `laravel/laravel` v13.11.0 com `laravel/framework` 13.48.0 (≥ 13.23).

**Decisão**: sem bloqueio.
