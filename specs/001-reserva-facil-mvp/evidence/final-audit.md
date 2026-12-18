# Evidência — Fase 17 / T162: auditoria do Git

Executada em 2026-12-18 (árvore de trabalho antes dos arquivos desta fase). Sem commit, push nem publicação.

| Verificação | Comando / método | Resultado |
|---|---|---|
| Arquivos rastreados | `git ls-files` | 229 arquivos |
| `.env`, `.env.testing`, `vendor/`, SQLite, logs, chaves, `storage/api-docs/` rastreados | `git ls-files` filtrado | **nenhum** (somente `.env.example`, sem valores secretos) |
| Itens ignorados presentes no disco | `git status --short --ignored` | `.env`, `.env.testing`, `vendor/`, `storage/api-docs/`, `storage/logs/`, caches e views compiladas, `.specify/feature.json` — todos ignorados |
| Senha de banco real (dev e testes) em arquivos rastreados ou na árvore de trabalho | busca por valor literal (sem imprimir) em `git grep` e na árvore (`app`, `tests`, `config`, `database`, `routes`, `specs`, `docs`, `.github`, `README.md`) | **0 ocorrências** |
| `APP_KEY` real em arquivos destinados ao Git | busca por valor literal | **0 ocorrências** |
| Tokens Sanctum reais, chaves privadas, chaves de nuvem | `git grep -E` padrões `N|token`, `PRIVATE KEY`, `AKIA…` | 2 correspondências, **ambas fixtures fictícias de testes** (`IdentificacaoTest.php`, `IsolamentoDoBancoTest.php`) |
| E-mails | `git grep` de padrões de e-mail | apenas domínio `example.test`/`example.com` |
| Dados da empresa | `git grep -i wrtecnologia` | 3 menções, todas em textos de governança (`README.md` antigo, `SDD_GUIDE.md`, `tasks.md`) dizendo para **não** incluir dados da empresa |
| Credenciais da CI | `.github/workflows/ci.yml` | valores descartáveis, exclusivos do contêiner efêmero do serviço PostgreSQL; sem `secrets` |
| Administrador de demonstração | busca de seeders/migrations/fábricas | **só por comando local** `reservafacil:create-admin` (senha por prompt oculto ou `ADMIN_PASSWORD`); nenhum administrador no Git |

Nenhuma credencial real foi encontrada entre os arquivos destinados ao versionamento.

## Observação
Os commits já existentes carregam os metadados do autor configurado no Git local (nome e e-mail do responsável); é o comportamento normal do Git e não foi alterado.
