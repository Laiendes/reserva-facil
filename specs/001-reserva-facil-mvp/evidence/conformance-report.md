# Relatório de conformidade final (T165)

Data: 2026-12-18 · Branch `feature/reserva-facil-mvp` · Base: commit `9ea6264` + artefatos da Fase 17 (não commitados).
Legenda: **VT** = verificado por teste automatizado · **VM** = verificação manual · **INC** = incompleto · **NE** = não executado.
Evidências de execução: `final-run.md` (720 testes / 3055 asserções; Pint OK; OpenAPI gerado; concorrência 27 testes / 290 asserções), `final-routes.md`, `final-audit.md`, `demo.md`, `concurrency.md`, `test-coverage-check.md`.

## 1. Constituição I–VI

| Princípio | Status | Evidência |
|---|---|---|
| I — Escopo e revisão humana | VT + processo | `Meta/RastreabilidadeTest`; 14 operações exatas (`final-routes.md`, `Docs/CoberturaOpenApiTest`); checkpoints 1–16 aprovados pelo responsável; nada fora do escopo implementado |
| II — SRP e arquitetura em camadas | VT | `tests/Arch/CamadasTest`, `AcessoADadosTest` (+ `AnalisadorDeCamadas`): acesso a dados só em Repositories; Controllers finos |
| III — Integridade e segurança das reservas | VT | Exclusion Constraint + `FOR UPDATE` do espaço; `RestricaoDeExclusaoTest`; 115 rodadas de concorrência real sem sobreposição; sem segredos expostos (`final-audit.md`) |
| IV — Convenções e contratos de API | VT | `FormatoDeErroTest`, `CoberturaOpenApiTest`; Enums com sufixo `Enum`; Form Requests e API Resources |
| V — Testes e qualidade | VT | Pest em PostgreSQL isolado (`reserva_facil_test`, guarda em `TestCase`); Pint `--test` OK; descrições em português |
| VI — Governança Spec First | Processo | Constituição, spec e plano preservados; tasks.md atualizado só após verificação; T155 registrada como parcial (aprovada com ressalva); T159 concluída após a execução remota da CI |

## 2. Histórias de usuário

| US | Status | Evidência principal |
|---|---|---|
| US-01 Cadastro | VT | `Auth/CadastroTest` (CA-01.1–01.4) |
| US-02 Sessão | VT | `LoginTest`, `IdentificacaoTest`, `LogoutTest`, `RotasProtegidasTest` (CA-02.1–02.5) |
| US-03 Espaços | VT | `CadastroDeEspacoTest`, `EdicaoDeEspacoTest`, `AlteracaoDeHorarioTest`, `DesativacaoPreservaReservasTest` (CA-03.1–03.6) |
| US-04 Consulta de espaços | VT | `ConsultaDeEspacosTest` (CA-04.1–04.3) |
| US-05 Disponibilidade | VT | `DisponibilidadeTest`, `AvailabilityCalculatorTest` (CA-05.1–05.5) |
| US-06 Criar reserva | VT | `CriacaoDeReservaTest`, `ValidacaoDeReservaTest`, `ConflitoDeReservaTest`, `ResponsavelDaReservaTest`, concorrência (CA-06.1–06.7) |
| US-07 Minhas reservas | VT | `MinhasReservasTest` (CA-07.1–07.4) |
| US-08 Cancelar | VT | `CancelamentoTest`, `CancelamentoNaoElegivelTest`, `CancelamentoAtomicoTest`, `CancelamentoDuploSimultaneoTest` (CA-08.1–08.4) |
| US-09 Listagem administrativa | VT | `ListagemAdministrativaTest`, `FiltrosAdministrativosTest` (CA-09.1–09.4) |

## 3. Critérios de aceite (42) e regras de negócio (14)

Todos os 42 CA e as 14 RN aparecem em títulos ou grupos de testes; `Meta/RastreabilidadeTest` falha se algum faltar (contagens por CA/RN em `test-coverage-check.md` §1). Status: **42/42 VT; 14/14 VT.**
Mapeamento RN→CA conforme tabela de `spec.md` "Regras de negócio" (RN-01…RN-14), todos com testes diretos (ver `test-coverage-check.md`).

## 4. Matriz de permissões

| Linha da matriz | Status | Evidência |
|---|---|---|
| Cadastro/login só visitante | VT | CA-01.x, CA-02.x |
| Identificar conta/sair exige autenticação | VT | `RotasProtegidasTest` (CA-02.4/02.5) |
| Listar/consultar espaços (comum: ativos; admin: todos) | VT | `ConsultaDeEspacosTest` |
| Disponibilidade: espaço inativo → usuário comum recebe **404**; administrador recebe **409 `space_inactive`** | VT | `DisponibilidadeTest` (CA-05.x, decisão 10.2-7) |
| Gerir espaços só admin | VT | CA-03.4 |
| Criar reserva / listar próprias / cancelar própria | VT | CA-06.1, CA-07.x, CA-08.x |
| Listagem administrativa só admin | VT | CA-09.4 |
| Ninguém cancela reserva alheia (nem admin) | VT | CA-08.3 |

## 5. Casos de borda e fora do escopo

- 14 casos de borda de intervalo + 6 "outros casos": **todos VT** (`test-coverage-check.md` §2–3).
- Fora do escopo (pagamentos, recorrência, lista de espera, notificações, integrações, mobile, multiempresa, frontend, exclusão física, edição/remarcação de reserva, recuperação de senha, refresh token, relatórios): **nenhuma rota, tabela ou teste correspondente** — 14 operações de negócio exatas + 8 rotas auxiliares do framework/Swagger (`final-routes.md`). Status: VT (cobertura de rotas) + auditoria.

## 6. Critérios de sucesso

| SC | Status | Evidência / observação |
|---|---|---|
| SC-001 zero sobreposições, inclusive simultâneas | VT | `RestricaoDeExclusaoTest` + grupo `concurrency` (27 testes, 115 rodadas reais, sem sobreposição). Limite: concorrência é probabilística; sem teste de mutação do código de produção |
| SC-002 42 CA com evidência | VT | `RastreabilidadeTest`; nenhum CA sem evidência |
| SC-003 casos de borda de intervalo | VT | `AvailabilityCalculatorTest`, `ValidacaoDeReservaTest`, `ConflitoDeReservaTest` |
| SC-004 sem dados pessoais/segredos expostos | VT | CA-02.1 (login sem senha/hash), CA-05.4 (disponibilidade sem responsável), CA-09.1 (admin vê só id/nome/e-mail) |
| SC-005 fluxo completo pelo Swagger | **INC / VM parcial** | Fluxo completo provado por HTTP real automatizado (17 chamadas, 0 falhas, `demo.md`) e por testes. Execução manual na UI foi **parcial** (T155, aprovada com ressalva); passos restantes dispensados pelo responsável e **não declarados como executados** |
| SC-006 negações sem alterar dados | VT | CA-03.4, CA-06.7, CA-08.3, CA-09.4 |

## 7. Itens não executados / incompletos (e o que foi resolvido depois)

| Item | Status |
|---|---|
| CI remota no GitHub Actions (T159) | **Executada com sucesso em 2026-12-18** (PR #1, commit `36f9bbd`, 720 testes / 3055 asserções; confirmada pelo responsável; ver `ci.md` §5). *Histórico: no momento da Fase 17 constava como NE.* |
| Execução manual completa do Swagger UI (T155) | **INC** — aprovada com ressalva |
| `actionlint` do workflow | **NE** — download da imagem de terceiros negado pelo ambiente |

## 8. Não conformidades

Nenhuma não conformidade de código, contrato ou arquitetura foi encontrada na Fase 17. Nada em código de produção, testes, migrations ou contrato foi alterado.
