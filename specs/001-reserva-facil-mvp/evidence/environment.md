# Evidência T001 — Pré-requisitos do host (WSL)

**Verificação**: 2026-12-18 (após reinício da sessão e reativação da integração do Docker Desktop) · **Resultado: APROVADO**

Ambiente: Ubuntu 24.04.5 LTS no WSL 2 (kernel 6.6.87.2-microsoft-standard-WSL2).

| Item | Resultado |
|---|---|
| git | OK — 2.43.0 |
| curl | OK — 8.5.0 |
| python3 | OK — 3.12.3 |
| docker (cliente) | OK — 29.7.2 (`/usr/bin/docker`) |
| docker compose | OK — v5.4.0 |
| `docker info` / `docker ps` | OK — Engine 29.7.2 (Docker Desktop), acesso sem `sudo` (grupo `docker` ativo na sessão) |
| php ≥ 8.5 | OK — 8.5.14 (NTS), `PHP_VERSION_ID >= 80500` |
| composer 2.x | OK — 2.11.4 (`/home/santana/.local/bin/composer`) |
| extensões PHP | OK — `curl`, `intl`, `mbstring`, `pdo_pgsql`, `pgsql`, `xml`, `zip` |

Não foi usado `--ignore-platform-reqs`. Nenhum pacote foi instalado e nenhuma permissão foi alterada.

## Histórico

- 2026-12-17: bloqueio (Docker sem integração WSL, PHP e Composer ausentes).
- 2026-12-18 (1.ª tentativa): PHP e Composer OK; `docker info` com `permission denied` (sessão sem o grupo `docker`).
- 2026-12-18 (2.ª tentativa, esta): todos os itens aprovados.
