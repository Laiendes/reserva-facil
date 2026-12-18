# Evidência — US-08: Cancelar minha reserva (Fase 11, T110–T118)

## Implementação (estratégia R14)

| Camada | Arquivo | Conteúdo |
|--------|---------|----------|
| Exceção | `app/Exceptions/Domain/ReservationNotCancellableException.php` | 409 `reservation_not_cancellable`, "A reserva não pode ser cancelada." |
| Repository | `ReservationRepository::cancelIfEligible(id)` | Transação → `SELECT … FOR UPDATE` da linha da reserva → **uma única** leitura de `clock_timestamp()` **depois do lock** (`ref`, texto UTC `Y-m-d H:i:s.uP`) → `UPDATE … SET status='cancelled', cancelled_at=:ref, updated_at=:ref WHERE id=? AND status='confirmed' AND starts_at > :ref` (o mesmo `ref` nos três usos) → commit. Zero linhas → `null`; sucesso → reserva com `space` carregado pelo próprio Repository. Sem `now()`/`CURRENT_TIMESTAMP`. Cita `reservations.status`, `reservations.cancelled_at`, `reservations.starts_at` (data-model.md). |
| Service | `ReservationService::cancel(actor, id)` | Reaproveita `showMine`: inexistente → 404, de outro (admin inclusive) → 403; pré-checagem com `BusinessClock::now()` (não confirmada ou `starts_at` não estritamente posterior a agora → 409); `cancelIfEligible` vazio → 409. Sem query, transação ou lock. |
| Controller / rota | `ReservationController::cancel`, `routes/api.php` | `PATCH reservations/{reservation}/cancel` (`whereNumber`), `auth:sanctum`, `RouteId::parse`, 200 com `ReservationResource` (reutilizado). |

Nenhum status novo, nenhuma exclusão de registros, migrations e Exclusion Constraint intactas.

## Cobertura dos critérios de aceite

| Critério | Testes |
|----------|--------|
| CA-08.1 / RN-10 | cancela a própria futura (status `cancelled`, `cancelled_at` em `-03:00`, registro e dados preservados); com espaço desativado; administrador cancela as suas; aparece no histórico da lista; sem rota de exclusão (DELETE → 405), só PATCH |
| CA-08.2 / RN-07 | disponibilidade antes (1 ocupado) e depois (livre); outra pessoa cria a reserva do mesmo intervalo (201); o registro cancelado continua consultável (detalhe 200 `cancelled`; 2 registros, 1 confirmado) |
| CA-08.3 / RN-08 | outro usuário e administrador → 403 `forbidden`, sem alterar linhas; corpo/parâmetros `user_id`/`owner_id` ignorados; 401 sem token e com token inválido |
| CA-08.4 / RN-14 | inexistente → 404 (e ids `0`, `abc`, bigint+1 → 404; `9223372036854775807` → 404); já cancelada, em andamento e passada → 409 sem alterar o registro; cancelar duas vezes → 200 e 409 mantendo o primeiro `cancelled_at`; alheia e inelegível → 403 (não 409) |
| Unit (Service com double do Repository e `setTestNow`) | `agora == início` → rejeitada (sem chamar o Repository); 1 s depois do início → rejeitada; 1 min e 1 s antes → elegível; em andamento; passada; cancelada futura; resultado vazio → 409; 404; 403 mesmo inelegível; relógio mockado e não o do banco |
| Repository com relógio real do banco (T117) | `cancelled_at` entre `clock_timestamp()` anterior e posterior à chamada, `updated_at` idêntico; já iniciada/passada/cancelada/inexistente → `null` sem alterar linhas; segunda chamada não sobrescreve; ordem lock → um único `clock_timestamp()` → UPDATE; mesmo instante (microssegundos e offset) em `cancelled_at`, `updated_at` e na condição `starts_at`; varredura do código do método (sem `now()`/`NOW()`/`CURRENT_TIMESTAMP`/`statement_timestamp`, exatamente uma leitura de `clock_timestamp()`) |

Tokens Sanctum reais; reservas por factory; margens de ≥ 30 min nas reservas do relógio real; fronteiras no relógio mockado.

## Resultados

- Testes US-08: 37 passando, 142 asserções (CancelamentoTest 10, CancelamentoNaoElegivelTest 10, CancelamentoAtomicoTest 6, ElegibilidadeDeCancelamentoTest 11); escritos antes da implementação (31 falhavam).
- Suíte completa: 491 testes, 2008 asserções, todos passando.
- `sail pint --test`: aprovado.
- Varredura de camadas: nenhuma query/`DB::`/`where`/`save`/`update`/`load`/lock em Service, Controller ou Resource (os `now()` achados são `BusinessClock::now()`).
- Mutações (todas restauradas; 37 passam ao final): `clock_timestamp()` → `now()` = 3 falhas; sem a condição `starts_at > ref` = 3; sem `FOR UPDATE` = 1; sem checagem de proprietário = 4; `>` → `>=` na fronteira do Service = 1; sem o filtro `status = confirmed` = 2.
- Banco de testes: `reserva_facil_test` (guarda do `TestCase`, só PostgreSQL).
- `route:list`: `PATCH api/reservations/{reservation}/cancel` → `ReservationController@cancel`.

## Divergências do plano

- Nenhuma. A corrida real entre cancelamentos e entre cancelamento e início não foi antecipada: é da Fase 14 (T135+). O teste de ordem (lock → relógio único → UPDATE) e a varredura do código cobrem o desenho de R14 no nível do Repository.
- A mensagem 409 "A reserva não pode ser cancelada." segue o exemplo do `openapi.yaml`.

Sem T119, Fase 12, US-09, commit ou push.

## Ajustes do Code Review do Checkpoint 11 (somente testes)

| # | Ajuste | Resultado |
|---|--------|-----------|
| 1 | Datas dinâmicas em `CancelamentoTest.php` | O `beforeEach` calcula, com o `BusinessClock` e o relógio real **antes** de congelar o da aplicação, o dia local 3 dias à frente (`$this->dia`) e então congela o relógio da aplicação no instante real (minuto cheio). `$this->dia` é usado nas factories, nas consultas de disponibilidade, na criação da reserva por outra pessoa e nas asserções (`starts_at`). O teste não depende mais de janeiro de 2027. `clock_timestamp()` do Repository não foi simulado nem substituído. |
| 2 | Fronteiras em `ElegibilidadeDeCancelamentoTest.php` | A reserva começa sempre em minuto cheio (`13:00:00Z`) e só o instante atual mockado muda: `13:00:01Z` (um segundo depois → 409) e `12:59:59Z` (um segundo antes → elegível). Os demais cenários (`agora == início`, 1 min antes, em andamento, passada, cancelada, vazio → 409, 404, 403, relógio mockado) foram preservados. Mutação `>` → `>=` no Service: o teste `agora == início` falha; restaurado, passa. |

Verificações: US-08 37 testes / 142 asserções; suíte completa 491 testes / 2008 asserções; `pint --test` aprovado. Código de produção, requisitos, contratos, migrations, dependências e concorrência inalterados. Sem T119, Fase 12, testes da Fase 14, commit ou push.
