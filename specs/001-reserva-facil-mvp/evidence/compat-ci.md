# Evidência T006 — Imagem PostgreSQL e ações da CI

**Verificação**: 2026-12-18 (`docker manifest inspect` e API pública do GitHub; nada instalado nem baixado).

## Imagem

`postgres:17-alpine`: manifesto disponível no registro. Plataformas: linux/386, linux/amd64, linux/arm, linux/arm64, linux/ppc64le, linux/riscv64, linux/s390x (inclui `linux/amd64`, usada pelo Sail e pelos *runners* do GitHub).

## Ações do GitHub (versões candidatas, sem SHAs inventados)

| Ação | Versão candidata (release mais recente) | Observação |
|---|---|---|
| `shivammathur/setup-php` | 2.41.0 (publicada em 2026-12-17) | O README documenta suporte a PHP 8.5 |
| `actions/checkout` | v7.0.1 (2026-07-20) | |
| `actions/cache` | v6.1.0 (2026-06-26) | Opcional |

Os SHAs de fixação **não** foram registrados: serão obtidos e verificados na documentação/repositórios oficiais na T157, antes de escrever o workflow (T156).

**Decisão**: sem bloqueio.
