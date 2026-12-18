# Conferência da matriz de cobertura (T130–T132)

Fonte: matriz de cobertura de `plan.md`, tabela de rastreabilidade de `spec.md`, casos de borda de `spec.md` e de `docs/sdd/SPECIFICATION.md`.
**A presença de um ID em um teste é indício; a coluna "Prova no corpo do teste" resume o comportamento realmente verificado.**
Estado em 2026-12-18, atualizado após a Fase 14 (testes de concorrência real, `evidence/concurrency.md`).

## 1. Rastreabilidade automática (`tests/Meta/RastreabilidadeTest.php`, T131)

> Revisão CP13: comentários e docblocks são desconsiderados antes de extrair títulos e grupos (mesma função na varredura real e nas fixtures); um `it()` ou `group()` comentado não conta como cobertura.

IDs lidos de **títulos de testes e `->group()`**, não de comentários. A contagem é de declarações de teste (um `it` com *dataset* conta uma vez; as execuções dos *datasets* estão em `phase13.md`).

| CA | Testes (títulos) | Arquivos de teste (nº de testes) |
|----|---|---|
| CA-01.1 | 3 | Cadastro (3) |
| CA-01.2 | 7 | Cadastro (7) |
| CA-01.3 | 2 | Cadastro (2) |
| CA-01.4 | 4 | Cadastro (4) |
| CA-02.1 | 8 | Login (8) |
| CA-02.2 | 9 | Login (9) |
| CA-02.3 | 4 | Identificacao (4) |
| CA-02.4 | 6 | Logout (5), RotasProtegidas (1) |
| CA-02.5 | 10 | Identificacao (1), Logout (1), RotasProtegidas (8) |
| CA-03.1 | 5 | CadastroDeEspaco (5) |
| CA-03.2 | 5 | AlteracaoDeHorario (1), CadastroDeEspaco (4) |
| CA-03.3 | 11 | EdicaoDeEspaco (11) |
| CA-03.4 | 4 | CadastroDeEspaco (2), EdicaoDeEspaco (2) |
| CA-03.5 | 8 | CriacaoDeReserva (2), DesativacaoPreservaReservas (3), MinhasReservas (1), EstadoDoEspacoSimultaneo (2) |
| CA-03.6 | 14 | AlteracaoDeHorario (11), DesativacaoPreservaReservas (1), EstadoDoEspacoSimultaneo (2) |
| CA-04.1 | 5 | ConsultaDeEspacos (5) |
| CA-04.2 | 5 | ConsultaDeEspacos (5) |
| CA-04.3 | 3 | ConsultaDeEspacos (3) |
| CA-05.1 | 17 | AvailabilityCalculator (9), Disponibilidade (8) |
| CA-05.2 | 3 | Disponibilidade (3) |
| CA-05.3 | 12 | AvailabilityCalculator (7), Disponibilidade (5) |
| CA-05.4 | 9 | Disponibilidade (9) |
| CA-05.5 | 3 | Disponibilidade (3) |
| CA-06.1 | 4 | CriacaoDeReserva (4) |
| CA-06.2 | 2 | CriacaoDeReserva (2) |
| CA-06.3 | 8 | ConflitoDeReserva (1), ValidacaoDeReserva (7) |
| CA-06.4 | 4 | ConflitoDeReserva (4) |
| CA-06.5 | 6 | ConflitoDeReserva (4), SemConflitoSimultaneo (2) |
| CA-06.6 | 5 | CriacaoSimultanea (2), SobreposicaoParcialSimultanea (1; 2 execuções do *dataset*), SemConflitoSimultaneo (2) |
| CA-06.7 | 4 | ResponsavelDaReserva (4) |
| CA-07.1 | 13 | ListagemAdministrativa (1), MinhasReservas (12) |
| CA-07.2 | 4 | MinhasReservas (4) |
| CA-07.3 | 1 | MinhasReservas (1) |
| CA-07.4 | 5 | MinhasReservas (5) |
| CA-08.1 | 8 | Cancelamento (6), CancelamentoAtomico (1), ElegibilidadeDeCancelamento (1) |
| CA-08.2 | 1 | Cancelamento (1) |
| CA-08.3 | 4 | Cancelamento (3), ElegibilidadeDeCancelamento (1) |
| CA-08.4 | 18 | CancelamentoAtomico (3), CancelamentoNaoElegivel (7), ElegibilidadeDeCancelamento (7), CancelamentoDuploSimultaneo (1) |
| CA-09.1 | 11 | ListagemAdministrativa (11) |
| CA-09.2 | 6 | FiltrosAdministrativos (6) |
| CA-09.3 | 8 | FiltrosAdministrativos (8) |
| CA-09.4 | 3 | ListagemAdministrativa (3) |

| RN | Testes (títulos/grupos) | Arquivos de teste (nº de testes) |
|----|---|---|
| RN-01 | 11 | CadastroDeEspaco (1), CriacaoDeReserva (1), EdicaoDeEspaco (1), Identificacao (1), Logout (1), RotasProtegidas (6) |
| RN-02 | 5 | CriacaoDeReserva (2), DesativacaoPreservaReservas (1), EstadoDoEspacoSimultaneo (2) |
| RN-03 | 5 | ConflitoDeReserva (1), ValidacaoDeReserva (4) |
| RN-04 | 2 | ValidacaoDeReserva (2) |
| RN-05 | 10 | AlteracaoDeHorario (6), ValidacaoDeReserva (2), EstadoDoEspacoSimultaneo (2) |
| RN-06 | 7 | ConflitoDeReserva (3), SobreposicaoParcialSimultanea (1), RestricaoDeExclusao (3) |
| RN-07 | 4 | Cancelamento (1), ConflitoDeReserva (1), Disponibilidade (2) |
| RN-08 | 5 | Cancelamento (2), CancelamentoNaoElegivel (1), ElegibilidadeDeCancelamento (1), ListagemAdministrativa (1) |
| RN-09 | 11 | ConflitoDeReserva (3), CriacaoSimultanea (2), SobreposicaoParcialSimultanea (1), EstadoDoEspacoSimultaneo (2), RestricaoDeExclusao (3) |
| RN-10 | 6 | Cancelamento (3), MinhasReservas (3) |
| RN-11 | 2 | ValidacaoDeReserva (2) |
| RN-12 | 6 | CadastroDeEspaco (1), ConsultaDeEspacos (1), CriarAdministrador (3), EdicaoDeEspaco (1) |
| RN-13 | 6 | Cadastro (2), CriarAdministrador (3), ResponsavelDaReserva (1) |
| RN-14 | 11 | CancelamentoAtomico (2), CancelamentoNaoElegivel (3), ElegibilidadeDeCancelamento (5), CancelamentoDuploSimultaneo (1) |

Verificações automáticas: 42 CA e 14 RN definidos em `SPECIFICATION.md` e idênticos em `spec.md`; **todos os 42 CA** e as 14 RN em título ou grupo de teste (a exceção temporária do CA-06.6 foi removida na Fase 14); nenhum ID citado nos testes inexiste na especificação. As contagens desta tabela para as linhas atualizadas na Fase 14 foram recalculadas por varredura de títulos e grupos sem comentários (declarações de teste, não execuções).

**Omissão pontual encontrada (T130):** RN-04 aparecia apenas em um comentário de cabeçalho. Foram acrescentados, sem alterar nenhum teste existente, o teste *"o fim deve ser posterior ao início… (CA-06.3, RN-04)"* (3 linhas de dataset) e o do menor intervalo aceito (1 minuto), em `ValidacaoDeReservaTest.php`.

## 2. Itens que dependiam da Fase 14 e itens ainda não comprovados

| Item | Situação | Evidência |
|------|----------|-----------|
| **CA-06.6** (sem sobreposição sob concorrência) | **comprovado** por processos PHP independentes pela pilha HTTP completa: 2 e 8 processos, sobreposição parcial, intervalo contido, adjacentes e espaços distintos; estado final conferido no PostgreSQL; 5 execuções completas do grupo, todas aprovadas | `evidence/concurrency.md` |
| **RN-09** | **comprovado** (criação, estado do espaço, cancelamento e Exclusion Constraint com duas conexões) | idem |
| **CA-08.4**, cancelamento duplo concorrente | **comprovado**: um 200 e um 409 `reservation_not_cancellable` em 25 rodadas; `cancelled_at` único, dentro da janela real da operação | idem |
| **CA-03.5** e **CA-03.6**, concorrência criação × desativação e criação × horário | **comprovados**: 30 rodadas de cada (reexecutadas após o CP14), todas em um dos dois desfechos previstos (A ou B), ambos observados; criação × desativação pode ter ambas com sucesso, criação × horário incompatível nunca | idem |
| **SC-001** | evidência de execução obtida (zero sobreposições confirmadas em todas as rodadas); **a declaração formal do SC-001 fica para a revisão do Checkpoint 14 e a validação final (Fase 17)** | idem |
| Contrato OpenAPI × rotas (`api-docs.json`) | **ainda não comprovado**: 14 rotas conferidas por `route:list` e por `RotasProtegidasTest` | Fase 15 (geração do Swagger) |

## 3. Matriz do plano × testes (T132)

| Critério | Cenários do plano | Prova no corpo do teste (arquivo) | Situação |
|----------|-------------------|-----------------------------------|----------|
| CA-01.1 | conta comum; e-mail em minúsculas | Cadastro: 201, perfil comum, e-mail normalizado, senha de 8 caracteres | coberto |
| CA-01.2 | sem nome/e-mail, inválido, duplicado (e com maiúsculas), senha < 8, sem confirmação; nenhuma conta | Cadastro: *dataset* de 9 linhas + duplicidades + índice único real | coberto |
| CA-01.3 | `role`/`is_admin` com "admin", true, null, "", 0 | Cadastro: 12 linhas (2 chaves × 6 valores), nenhuma conta, nenhum admin | coberto |
| CA-01.4 | sem senha/hash na resposta; senha com hash | Cadastro: 4 testes | coberto |
| CA-02.1 | login devolve token que autentica em `/me` | Login | coberto |
| CA-02.2 | mesma 401 e mesma mensagem; 429 | Login: 5 tentativas/min, normalização, janela | coberto |
| CA-02.3 | `/me` só campos não sensíveis | Identificacao | coberto |
| CA-02.4 | logout 204; token passa a 401; outro token válido | Logout; RotasProtegidas (token revogado nas 12 operações) | coberto |
| CA-02.5 | *dataset* de todas as rotas protegidas, sem token e com token inválido | **RotasProtegidasTest (T127)**: 12 operações, 401 padronizado, método e entrada válidos, rota resolvida com `auth:sanctum`, controle positivo com dados reais e código HTTP exato do contrato (204/201/200), conjunto idêntico ao das rotas registradas, só cadastro e login públicos | coberto |
| CA-03.1 | admin cria; descrição opcional; nasce ativo | CadastroDeEspaco | coberto |
| CA-03.2 | nome ausente; capacidade 0/negativa/decimal/texto; abertura ≥ fechamento; horário malformado; nada criado | CadastroDeEspaco: *dataset* amplo | coberto |
| CA-03.3 | edita; desativa; reativa; inexistente → 404 | EdicaoDeEspaco | coberto |
| CA-03.4 | comum em POST/PATCH → 403 | CadastroDeEspaco, EdicaoDeEspaco | coberto |
| CA-03.5 | preserva reservas e histórico; nova reserva 409; reativar permite; concorrência | DesativacaoPreservaReservas, CriacaoDeReserva, MinhasReservas, **EstadoDoEspacoSimultaneo (Fase 14)** | coberto, inclusive a concorrência |
| CA-03.6 | fechar antes do fim; abrir depois do início; em andamento; aceita encerradas/canceladas; horário mantido; capacidade/descrição; concorrência | AlteracaoDeHorario (13 testes), **EstadoDoEspacoSimultaneo (Fase 14)** | coberto, inclusive a concorrência |
| CA-04.1–04.3 | visibilidade por perfil; 404; campos sem dados pessoais | ConsultaDeEspacos | coberto |
| CA-05.1–05.5 | ordem, livres sem sobreposição, hoje exclui o passado, 10:15:30 → 10:16, 10:15:00; canceladas/outros espaços; vazio/ocupado/após fechamento; 422/404/409; fotografia | AvailabilityCalculator (Unit) e Disponibilidade | coberto |
| CA-06.1 | cria vinculada ao autenticado | CriacaoDeReserva | coberto |
| CA-06.2 | `space_id` inexistente → 422; inativo → 409 | CriacaoDeReserva | coberto |
| CA-06.3 | passado (relógio real); fim = início; fim < início; dias diferentes; 07:59–09:00; 17:00–18:01; segundos ≠ 0; offset ausente; offsets e virada UTC; nada criado | ValidacaoDeReserva (*dataset* grande), ConflitoDeReserva | coberto |
| CA-06.4 | *dataset* dos casos de borda de conflito | ConflitoDeReserva: 7 linhas de conflito e 5 de permitidas | coberto |
| CA-06.5 | adjacência antes e depois; cancelada; outro espaço; várias adjacentes | ConflitoDeReserva | coberto |
| **CA-06.6** | concorrência real: 2 e 8 processos, parcial, contido, adjacentes, espaços distintos | CriacaoSimultanea, SobreposicaoParcialSimultanea, SemConflitoSimultaneo (processos independentes, pilha HTTP, estado final no banco) | **comprovado na Fase 14** (`concurrency.md`) |
| CA-06.7 | `user_id` com valor, null, "" | ResponsavelDaReserva: 8 valores | coberto |
| CA-07.1–07.4 | própria, paginação, admin só as suas, 403, vazia, 404 | MinhasReservas (35 execuções) | coberto |
| CA-08.1–08.4 | cancelar; liberar; 403; 404/409; duplo concorrente | Cancelamento, CancelamentoNaoElegivel, CancelamentoAtomico, ElegibilidadeDeCancelamento, **CancelamentoDuploSimultaneo (Fase 14)** | coberto, inclusive o duplo concorrente |
| CA-09.1–09.4 | lista global; filtros; interseção; 403 | ListagemAdministrativa, FiltrosAdministrativos | coberto |

### Os 14 casos de borda de intervalo (espaço 08:00–18:00, reserva 10:00–11:00)

| # | Solicitação | Esperado | Teste |
|---|-------------|----------|-------|
| 1 | 09:00–10:00 | permitida | ConflitoDeReserva, *dataset* "permite a reserva que não se sobrepõe" |
| 2 | 09:30–10:30 | conflito | *dataset* "rejeita a sobreposição… 409" |
| 3 | 10:00–11:00 | conflito | idem |
| 4 | 10:15–10:45 | conflito (contida) | idem |
| 5 | 10:30–11:30 | conflito | idem |
| 6 | 09:00–12:00 | conflito (contém) | idem |
| 7 | 11:00–12:00 | permitida | *dataset* de permitidas |
| 8 | 08:00–09:00 | permitida (abertura inclusiva) | *dataset* de permitidas; ValidacaoDeReserva (extremos) |
| 9 | 17:00–18:00 | permitida (fechamento) | *dataset* de permitidas; ValidacaoDeReserva (extremos) |
| 10 | 07:59–09:00 e 17:00–18:01 | rejeitada | *dataset* "intervalos inválidos" (422) e ValidacaoDeReserva |
| 11 | 12:00–12:00 e 13:00–12:00 | rejeitada | idem; teste novo de RN-04 |
| 12 | 17:00–08:00 do dia seguinte | rejeitada | idem |
| 13 | 10:00–11:00 em outro espaço | permitida | "não considera conflito uma reserva de outro espaço" |
| 14 | 10:00–11:00 após cancelar a existente | permitida | ConflitoDeReserva (cancelada por factory) e CancelamentoTest (cancelada pelo endpoint, depois POST) |

### Outros casos de borda

| Caso | Teste | Situação |
|------|-------|----------|
| Espaço livre, totalmente ocupado, várias adjacentes, sem intervalos negativos ou de duração zero | AvailabilityCalculator (Unit) e Disponibilidade | coberto |
| Comum tenta perfil administrativo | Cadastro (`role`/`is_admin`) e CriarAdministrador (sem rota HTTP) | coberto |
| Comum tenta reservar por outra pessoa | ResponsavelDaReserva | coberto |
| Dia atual parcialmente decorrido | Disponibilidade e AvailabilityCalculator (hoje, 10:15:30, em andamento, após o fechamento) | coberto |
| Cancelamento repetido, iniciada, alheia, inexistente | CancelamentoNaoElegivel, CancelamentoTest, ElegibilidadeDeCancelamento | coberto |
| Duas criações simultâneas (inclusive parcialmente sobrepostas) | CriacaoSimultanea, SobreposicaoParcialSimultanea (processos reais) | coberto |
| Estado/horário do espaço × criação concorrentes | EstadoDoEspacoSimultaneo (30 + 30 rodadas reais; ordens determinísticas) | coberto |

## 4. Lacunas

- Nenhuma lacuna de cenário dentro do escopo atual além da omissão de RN-04 (corrigida).
- Fase 14 concluída; permanecem não comprovados apenas os itens da seção 2 marcados como pendentes (contrato OpenAPI × rotas, Fase 15; declaração formal do SC-001).
