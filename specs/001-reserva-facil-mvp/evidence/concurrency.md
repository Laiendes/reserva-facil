# Evidência — Fase 14: testes de concorrência real (T134–T143)

Resultados reais (reexecutados após o Code Review do Checkpoint 14; seção 7), obtidos em 2026-12-18 no Sail (PHP 8.5, PostgreSQL 17, banco `reserva_facil_test`). Nenhum código de produção, migration, contrato ou a estratégia de concorrência foi alterado. Nenhuma credencial, token ou senha consta neste arquivo nem nos logs de resultado (`storage/logs/concurrency-results.jsonl` guarda só status, códigos e tempos).

## 1. Arquivos

| Tarefa | Arquivo |
|--------|---------|
| T134 | `tests/Support/concurrent_request.php` (processo filho) |
| T135 | `tests/Concurrency/Support/ConcurrentRunner.php` (orquestração) e registro do grupo em `tests/Pest.php` |
| T136 | `tests/Concurrency/CriacaoSimultaneaTest.php` |
| T137 | `tests/Concurrency/SobreposicaoParcialSimultaneaTest.php` |
| T138 | `tests/Concurrency/SemConflitoSimultaneoTest.php` |
| T139 | `tests/Concurrency/EstadoDoEspacoSimultaneoTest.php` |
| T140 | `tests/Concurrency/CancelamentoDuploSimultaneoTest.php` |
| T141 | `tests/Concurrency/RestricaoDeExclusaoTest.php` |
| T142 | `tests/Concurrency/IsolamentoDoBancoTest.php` |
| — | `tests/Support/SanitizadorDeDiagnostico.php` (Code Review CP14), `phpunit.xml` (suíte `Concurrency`), `tests/Meta/RastreabilidadeTest.php` (exceção do CA-06.6 removida), `evidence/test-coverage-check.md` |

## 2. Mecanismo

**Isolamento.** `Tests\TestCase` já valida a configuração e `current_database()` (nome exato `reserva_facil_test`) antes de qualquer trait. O `ConcurrentRunner` repete `TestCase::validarConexaoDeTestes()` antes de: migração aditiva (só se faltar a tabela), cada `TRUNCATE`, montar o ambiente dos filhos e iniciar qualquer filho. Os testes do grupo **não** usam `RefreshDatabase` nem transação envolvente (`tests/Pest.php` registra a pasta `Concurrency` só com `TestCase`).

**Ambiente dos filhos.** Montado explicitamente a partir da configuração **efetiva** da conexão do pai (`APP_ENV=testing`, `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `DB_URL=''`, cache/sessão/fila em memória). O filho recusa-se (código de saída 2, sem `READY`) se `APP_ENV` ≠ `testing`, se `DB_DATABASE` ≠ `reserva_facil_test`, se a configuração efetiva ≠ esse banco ou se `current_database()` ≠ esse banco.

**Dados commitados.** O pai cria usuários, tokens Sanctum reais (`createToken`), espaços e reservas por factories, sem transação; antes de iniciar os filhos uma **conexão nova e independente** confirma o banco e que não há transação aberta no pai.

**Barreira (R10).** O pai inicia N processos PHP (`Symfony\Component\Process`), envia a requisição por stdin; cada filho inicializa a aplicação, abre a própria conexão PostgreSQL, confirma o banco e escreve `READY`. O pai aguarda `READY` de **todos** (prazo de 40 s; falha se algum terminar antes), calcula `go_at = agora + 0,3 s`, envia `GO <go_at>` a todos, bombeia os processos até a largada e cada filho espera ativamente até `go_at` e despacha a requisição ao **kernel HTTP completo** (Rota → Middleware → Form Request → Controller → Service → Repository → PostgreSQL → Resource). Cada filho devolve `{status, code, body, started_at, finished_at}`; o pai espera os resultados (prazo de 60 s) e encerra, no `finally`, apenas os processos que ele próprio iniciou.

**Comprovação de simultaneidade.** Cada rodada confere que **todos os filhos largaram antes de qualquer um terminar** (`max(started_at) < min(finished_at)`); isso foi verdadeiro em todas as 115 rodadas, com dispersão de largada entre 0,00 e 88,6 ms (a maior, numa rodada de criação × desativação).

**Limpeza.** `TRUNCATE ... RESTART IDENTITY CASCADE` (somente `reservations`, `personal_access_tokens`, `spaces`, `users`; nunca `migrations`/`cache`) antes e depois de cada teste, sempre depois da guarda.

**Bug corrigido durante a construção (infra de teste, não produção):** o `Process` do Symfony só entrega o stdin pendente quando é "bombeado"; a primeira versão liberava o `GO` de um filho ~100 ms depois do outro, e o teste de simultaneidade acusou. O runner passou a bombear todos os filhos até a largada.

## 3. Resultados por cenário (5 execuções completas do grupo após o Code Review do CP14, 115 rodadas)

Estado final sempre consultado diretamente no PostgreSQL, com **zero reservas confirmadas sobrepostas** (`[início, fim)`) em todas as rodadas.

| Cenário (teste) | Rodadas | Resultado HTTP obtido | Estado final do banco |
|---|---|---|---|
| 2 criações, mesmo espaço e intervalo (CA-06.6, RN-09) | 5 | sempre um `201` e um `409 reservation_conflict` | 1 reserva confirmada, **do usuário dono do token do processo que recebeu o 201** (índice da requisição ⇒ usuário) |
| 8 criações, mesmo espaço e intervalo | 5 | sempre um `201` e sete `409 reservation_conflict` | 1 reserva confirmada, do usuário do processo vencedor |
| Sobreposição parcial 10:00–11:00 × 10:30–11:30 (RN-06) | 5 | sempre `201` + `409 reservation_conflict` | 1 reserva (a do 201) |
| Intervalo contido 10:00–11:00 × 10:15–10:45 | 5 | sempre `201` + `409 reservation_conflict` | 1 reserva (a do 201) |
| Adjacentes 10–11 e 11–12 (CA-06.5) | 5 | sempre `201` + `201` | 2 confirmadas, sem sobreposição |
| Espaços distintos, mesmo intervalo | 5 | sempre `201` + `201` | 1 confirmada em cada espaço |
| Criação × desativação (CA-03.5, RN-02) | 30 | **A** (`201` + `200`): 11 · **B** (`200` + `409 space_inactive`): 19 | espaço sempre inativo; A: reserva preservada e confirmada, `cancelled_at` nulo; B: nenhuma linha |
| Criação × alteração de horário 17–18 × fechamento 16:00 (CA-03.6, RN-05) | 30 | **A** (`201` + `409 space_hours_conflict`): 12 · **B** (`200` + `422 validation_failed`): 18 | A: fechamento permanece 18:00 e 1 reserva; B: fechamento 16:00 e nenhuma reserva; nunca `201` + `200` |
| Cancelamento duplo da mesma reserva (CA-08.4, RN-14) | 25 | sempre um `200` e um `409 reservation_not_cancellable` | registro mantido, `cancelled` uma única vez; `cancelled_at` dentro da janela real da operação, `= updated_at`, anterior ao início da reserva e igual (ao segundo) ao devolvido pelo 200 |

Criação e desativação **podem** ambas ter sucesso (a desativação preserva a reserva confirmada); criação e alteração incompatível do horário **não podem**: uma é sempre recusada (a criação com `422 validation_failed`, ou a alteração com `409 space_hours_conflict`). Ambos os desfechos A e B ocorreram nos cenários de estado; cada rodada foi aceita **somente** se caísse em um dos dois, e qualquer combinação intermediária reprova. As variantes de **ordem determinística** (processos HTTP reais em sequência, não concorrência) provam cada ramo isoladamente, inclusive o código `validation_failed` da criação recusada depois da alteração.

**Exclusion Constraint, duas conexões independentes (RN-06, RN-09).** PIDs de backend distintos entre as duas sessões e o pai, todas em `reserva_facil_test`. Sobreposta (parcial, contida, idêntica) a uma confirmada commitada → `SQLSTATE 23P01`; adjacente (antes e depois), sobreposta **cancelada** e espaço distinto → aceitas; com a transação de A aberta, B com `lock_timeout = 500 ms` espera ≥ 0,4 s e falha com `55P03`; após o `rollback` de A, a mesma inserção de B é aceita. A restrição não é desabilitada, alterada ou substituída.

**Isolamento e diagnósticos (T142 e Code Review CP14).** O filho recusa `DB_DATABASE` = `reserva_facil`, `reserva_facil_test_2`, `postgres` e vazio, e `APP_ENV=local`, sem `READY`. O pai, com a configuração apontando para outro banco, lança "Guarda do banco de testes" em `preparar`, `limpar`, montagem do ambiente e `executar`, sem truncar dados nem iniciar filhos; `executar` também recusa um ambiente de filhos com outro banco. O ambiente dos filhos nasce de `DB::connection()->getConfig()` (conexão efetivamente resolvida), com `getDatabaseName()` e `current_database()` conferidos.

## 4. Execuções (T143, repetidas após o Code Review do CP14)

`sail artisan test --group=concurrency`, 27 testes e 290 asserções por execução, sem retry:

| Execução | Resultado | Duração |
|---|---|---|
| 1 | 27 aprovados | 48,2 s |
| 2 | 27 aprovados | 29,0 s |
| 3 | 27 aprovados | 35,5 s |
| 4 | 27 aprovados | 37,7 s |
| 5 | 27 aprovados | 37,6 s |

(Na primeira bateria, anterior ao Code Review, foram 5 execuções de 23 testes, todas aprovadas.) Nenhuma falha, nenhuma instabilidade.

## 5. Verificação final

- `sail artisan test` (Unit, Feature, Arch, Meta e Concurrency): **707 testes aprovados, 2906 asserções** (≈ 76 s).
- `sail pint --test`: aprovado.
- `RastreabilidadeTest`: exige os **42 CA** e as 14 RN em título ou grupo de teste, sem exceção.

## 6. O que esta evidência prova e não prova

- **Comprovado com execução real:** CA-06.6 (nenhuma sobreposição confirmada sob criações simultâneas, com os códigos 201/409 e o estado final no banco), CA-08.4 e RN-14 (cancelamento duplo), CA-03.5 e CA-03.6 (criação × estado/horário) e RN-09, além do *backstop* da Exclusion Constraint (RN-06).
- **SC-001:** a evidência de execução existe (zero sobreposições confirmadas em 115 rodadas); a **declaração formal** do SC-001 fica para a revisão do Checkpoint 14 e a validação final, e não é feita aqui.
- **Limites:** concorrência real é probabilística: 5 execuções sem falha aumentam a confiança, não a tornam prova matemática; a prova estrutural continua sendo o lock do espaço + a Exclusion Constraint. A fronteira de milissegundos do cancelamento (`starts_at > ref`) não é testada sob corrida (R14) e continua coberta por testes determinísticos. Não foi feita mutação do código de produção (proibida nesta fase); a capacidade dos testes de detectar falhas é indicada pelos guardas de simultaneidade e pelo bug de infraestrutura detectado na construção (seção 2).
- **Ainda não comprovado:** contrato OpenAPI × rotas gerado (Fase 15) e CI remota (Fase 16).

## 7. Ajustes do Code Review do Checkpoint 14

1. **`CriacaoSimultaneaTest`:** o índice de cada requisição é associado ao ID do usuário dono do token; nos cenários de 2 e 8 processos, a única reserva persistida pertence ao usuário do processo que recebeu o 201.
2. **`EstadoDoEspacoSimultaneoTest`:** a criação recusada depois da alteração do horário agora também confere `code = validation_failed`, na corrida e na variante determinística; o comentário inicial foi corrigido (criação × desativação podem ambas ter sucesso; criação × alteração incompatível, não).
3. **Diagnósticos sem segredos:** novo `tests/Support/SanitizadorDeDiagnostico.php` substitui por marcadores, **antes de truncar**, os valores sensíveis do ambiente (senha, usuário, host, chaves, tokens, URLs), tokens Sanctum, `Bearer`, DSN com senha e `password=`. O filho desliga `display_errors`, ignora argumentos nas exceções e converte falhas inesperadas em `concurrent_request: falha inesperada: <Classe>: <mensagem sanitizada>` (sem pilha); o fluxo inteiro fica sob `try/catch` próprio porque o Laravel substitui o handler de exceções ao inicializar (a primeira versão, baseada em `set_exception_handler`, saía com código 0 e sem diagnóstico, e o teste novo a reprovou). O runner sanitiza de novo o stderr dos filhos, com a senha, o usuário e o host da execução, antes de truncar a 300 caracteres. Testes novos usam apenas valores **fictícios** e asserções booleanas: sanitizador (segredo no começo do texto e depois do truncamento), filho com credencial inválida fictícia (sem pilha, senha, usuário nem host) e runner (mensagem útil e sanitizada).
4. **`ambienteDosFilhos`:** passou a usar `DB::connection()->getConfig()`, conferindo `database`, `getDatabaseName()` e o nome da conexão; os testes de isolamento comparam o ambiente com a conexão resolvida e com `current_database()`.
