# Checklist final do SDD_GUIDE §9 (T166) e pacote de convergência (T167)

Data: 2026-12-18.

| # | Item | Estado | Evidência |
|---|---|---|---|
| 1 | Todos os CA mapeados e verificados | ✅ 42/42 | `conformance-report.md`, `test-coverage-check.md`, `RastreabilidadeTest` |
| 2 | PostgreSQL e concorrência real exercitados com transações independentes | ✅ | `concurrency.md`; grupo `concurrency` 27 testes / 290 asserções; 115 rodadas |
| 3 | Todos os testes e Pint passam | ✅ | `final-run.md`: 720 passed / 3055 asserções; `pint --test` OK |
| 4 | Swagger gerado e aberto; login, autorização e respostas corretos | ⚠️ parcial | Geração OK (14 operações); abertura/uso manual **parcial** (T155, aprovada com ressalva); fluxo completo por HTTP automatizado (`demo.md`) |
| 5 | CI configurada e execução verificada quando disponível | ✅ configurada e **executada remotamente com sucesso** (2026-12-18, PR #1, commit `36f9bbd`, 720 testes / 3055 asserções). *Na Fase 17 constava como não realizada.* | `ci.md` §5, `.github/workflows/ci.yml`; T159 concluída |
| 6 | README atualizado | ✅ | `README.md` (comandos e versões reais) |
| 7 | Segredos, tokens, dados pessoais e dependências locais fora do Git | ✅ | `final-audit.md` |
| 8 | Branch, diffs e commits revisados; publicação só após autorização | ⏳ pendente do responsável | Fase 17 não commitada; nada publicado |

## T167 — Pacote para convergência

Responsável: execute **`/speckit-converge`** (não executado por mim). Insumos: `conformance-report.md`, este arquivo, `final-run.md`, `final-routes.md`, `final-audit.md`, `demo.md`.

Lacunas conhecidas:
1. ~~CI remota não executada (T159)~~ — **resolvida** em 2026-12-18 (execução remota com sucesso, `ci.md` §5).
2. T155 parcial: UI do Swagger testada manualmente só em parte; restante dispensado.
3. `actionlint` não executado (imagem de terceiros negada).
4. Concorrência real é probabilística; sem mutação do código de produção para provar que os testes falhariam.
5. Limite de milissegundo do cancelamento sob corrida coberto de forma determinística, não por corrida real.
6. Comparação OpenAPI × contrato (T154) foi ad hoc, sem teste versionado.
7. Rotas auxiliares `storage/{path}` e `sanctum/csrf-cookie` são padrões do framework, mantidas.
8. Byte NUL interno em `name` no cadastro: **corrigido** (ver `nul-investigation.md`).
