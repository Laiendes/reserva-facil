# Evidências — US-06: Criar reserva (Fase 7), T078–T088

Nenhuma senha, hash ou token consta nestas evidências. Todos os testes HTTP usam tokens Sanctum reais (login pelo endpoint); reservas "existentes" e canceladas são criadas por *factory* (nenhum endpoint de cancelamento foi usado ou criado).

## Execução (ordem do tasks.md)
- **T078–T081** (escritos antes do código; 90 falhas iniciais): `CriacaoDeReservaTest`, `ValidacaoDeReservaTest`, `ConflitoDeReservaTest`, `ResponsavelDaReservaTest`.
- **T082** `StoreReservationRequest` (cita `reservations.space_id/starts_at/ends_at`): `space_id` inteiro estrito entre 1 e o maior `bigint`; `starts_at`/`ends_at` validados por `App\Rules\InstantWithOffsetRule` (ISO 8601 com offset explícito `Z`/`±HH:MM`, calendário válido, segundos e fração = 0); `user_id` com `missing` + *fallback* `array_key_exists` em `after()` (rejeita `null`/vazio).
- **T083** `ReservationConflictException` (409 `reservation_conflict`) e `SpaceInactiveException` (409 `space_inactive`).
- **T084** `ReservationRepository::createConfirmedUnderSpaceLock(spaceId, attributes, guard)`: transação → `SELECT … FOR UPDATE` da linha do espaço (**mesmo lock** de `SpaceRepository::updateUnderLock`) → *guard* do Service (recebe `null` se o espaço não existe e decide) → consulta de sobreposição `[início, fim)` → `INSERT` (em *savepoint*) → *commit*; qualquer exceção faz *rollback*. SQLSTATE `23P01` **da constraint `reservations_no_overlap_exclude`** vira o mesmo conflito; qualquer outro erro do banco propaga. `existsConfirmedOverlap`: confirmadas do mesmo espaço com `starts_at < fim` e `ends_at > início` (adjacência e canceladas não conflitam); instantes enviados como **string UTC `Y-m-d H:i:s.uP`**. A Exclusion Constraint **não foi alterada**.
- **T085** `ReservationService::create(User $actor, dados)`: responsável = `$actor->id`; precisão de minuto revalidada (defesa em profundidade); regras no *guard* sob o lock, nesta ordem: espaço inexistente → 422 `space_id`; RN-04 e RN-11 (422 `ends_at`); espaço inativo → 409 `space_inactive`; RN-03 com `BusinessClock::now()` **lido depois do lock** (422 `starts_at`); RN-05 pela hora **local** (422). Sem consultas no Service.
- **T086** `ReservationResource` (`id`, `space{id,name}`, `starts_at`/`ends_at`/`created_at`/`cancelled_at` em ISO 8601 `-03:00`; o `space` já vem carregado pelo Repository: sem consulta na serialização).
- **T087** `ReservationController::store` (fino) e `POST reservations` sob `auth:sanctum`.
- **T088** execução abaixo.

## Decisões de implementação
- **Ordem das validações no *guard*:** entradas inválidas (422) antes do estado do espaço (409); RN-03/RN-05 depois do teste de espaço ativo. Para um espaço inativo com horário inválido o resultado é 422 (RN-04/RN-11) ou 409 (RN-03/RN-05); a especificação não define essa precedência.
- **Início no mesmo minuto:** `starts_at` igual ao instante atual (minuto cheio) é aceito; se o instante atual já passou dos segundos, o início (que tem segundos = 0) está no passado e é rejeitado.
- **`space_id` como `integer:strict`:** `"1"` (texto) é recusado.

## Verificações
- `sail pest tests/Feature/Reservations`: **95 testes, 417 asserções, verdes**.
- `sail pest` completo: **345 testes, 1424 asserções, verdes**; guarda confirmou `reserva_facil_test`; só PostgreSQL. `sail pint --test`: verde.
- *Mutação:* sem `lockForUpdate()` o teste de ordem trava→agora→consulta→insert **falha**; sem a tradução do `23P01` o teste da constraint **falha** (a revalidação é desligada nesse teste e exigida com `once()`, de modo que só o `INSERT` e a constraint real do PostgreSQL produzem o 409). Restaurados, passam.
- Varredura de `::query(`, `DB::`, `->save(`, `::create(`, `lockForUpdate`, `->delete(`, `->where(` em `app/Http`, `app/Services`, `app/Rules`, `app/Support`, `app/Console`: **nenhuma ocorrência**.
- Banco `reserva_facil` (desenvolvimento): 0 usuários, 0 espaços e 0 reservas.
- Rota de negócio nova: `POST api/reservations` (sem disponibilidade, histórico nem cancelamento).
- **Concorrência real não está provada aqui:** os testes são sequenciais (inclusive o do 23P01). A prova com processos independentes é a Fase 14 (CA-06.6), conforme o tasks.md.

## Matriz de cobertura
| Critério | Testes |
|---|---|
| CA-06.1 | 201 com reserva confirmada do usuário autenticado; instantes gravados em UTC exatos; administrador reserva em nome próprio; campos ausentes/tipos inválidos (15 linhas) → 422 |
| CA-06.2 | `space_id` inexistente → 422 em `space_id`; espaço inativo → 409 `space_inactive`; sem criar reserva |
| CA-03.5 / RN-02 | após `PATCH is_active=false` (endpoint real) nova reserva → 409; reativado, volta a permitir; reservas existentes mantidas |
| RN-01 | sem token → 401 padrão, sem reserva |
| CA-06.3 / RN-03/04/05/11 | 23 linhas inválidas (passado, fim = início, fim < início, dias locais diferentes inclusive mesmo dia UTC, 07:59–09:00, 17:00–18:01, fora do horário, segundos ≠ 0, fração, offset ausente, formato/calendário inválidos); início passado com **relógio real**; limites exatos (início = agora; 08:00–18:00); offsets `Z`, `+00:00`, `+01:00`, `-05:00`, `+09:00` normalizados; virada de dia UTC × dia local; funcionamento em hora local |
| CA-06.4 / RN-06 | 7 sobreposições (parcial no início/fim, igual, contida, contém, 1 minuto) → 409 `reservation_conflict` sem alterar reservas; conflito com reserva de outra pessoa, em andamento |
| CA-06.5 / RN-07 | 5 linhas adjacentes/livres permitidas; várias adjacentes em sequência; outro espaço; reserva **cancelada (factory)** não bloqueia |
| CA-06.3 (casos de borda) | 5 solicitações rejeitadas do dataset de T080 (07:59–09:00, 17:00–18:01, 12:00–12:00, 13:00–12:00, 17:00→08:00 do dia seguinte) sem alterar reservas |
| CA-06.7 / RN-13 | `user_id` presente (id alheio, próprio, `null`, `""`, `0`, `false`, array, texto) → 422 sem reserva; responsável sempre o autenticado; campos fora do contrato ignorados |
| RN-09 (segunda camada) | 23P01 real traduzido para 409; erro de chave estrangeira (23503) **não** vira conflito e a conexão segue utilizável (*savepoint*); ordem lock → agora → consulta → insert; bindings em texto UTC com microssegundos |
| CA-06.6 | **Pendente por desenho:** concorrência real com processos independentes (Fase 14) |

## Ajustes do Code Review do Checkpoint 7

| # | Ajuste | Resultado |
|---|--------|-----------|
| 1 | Defesa em profundidade da precisão temporal no `ReservationService` | Confirmada a falha: `Carbon::parse('2027-01-20T10:00:00.0000001-03:00')` descarta a fração de 100 ns (só guarda microssegundos), então o Service aceitava o instante. Corrigido rejeitando antes da conversão, reutilizando a lógica da regra: novo método estático `InstantWithOffsetRule::hasSignificantFraction()`, usado pela própria regra e por `ReservationService::parseInstant()`. Resultado: `ValidationException` em `starts_at`/`ends_at`, sem reserva criada. Testes diretos no Service: início e fim com 100 ns (rejeitam) e frações só de zeros (aceitam). Mutação: com a pré-checagem desativada, os 2 testes de rejeição falham; restaurada, passam. |
| 2 | Virada de dia UTC | Teste agora usa `2027-01-20T23:30:00Z` → `2027-01-21T00:30:00Z` (datas UTC diferentes), que equivale a 20/01 20:30–21:30 em Fortaleza. Retorna 201, com instantes `-03:00` na resposta. |
| 3 | Conflito com reserva em andamento | Existente 11:00–12:00, agora 11:30 (14:30Z), nova 11:45–12:30: 409 `reservation_conflict`. Adjacência às 12:00 preservada (201). |
| 4 | Início passado com relógio real | Intervalo 10:00–11:00 do dia local anterior, calculado com `BusinessClock` real. Valida 422 apenas em `starts_at` (sem erro em `ends_at`), logo a rejeição vem de RN-03 e não de RN-11. |
| 5 | Responsabilidade | O cenário "id do próprio usuário" usa o ID real de Ana; removido `where('starts_at','like','%')`. |

Verificações: US-06 98 testes / 426 asserções passando; suíte completa 348 testes / 1433 asserções passando; `pint --test` aprovado.
Sem alteração em estratégia de concorrência, Exclusion Constraint, requisitos ou documentos aprovados. Sem T089, Fase 8, commit ou push.
