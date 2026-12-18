# Evidências — US-03: Gerenciar espaços (Fase 6), T063–T077

Nenhuma senha, hash ou token consta nestas evidências. Os testes de autorização usam tokens Sanctum reais (login pelo endpoint).

## Execução (ordem do tasks.md)
- **T063** `tests/Feature/Console/CriarAdministradorTest.php` (13 testes; escrito antes do comando): senha por prompt oculto com confirmação; `ADMIN_PASSWORD` em modo não interativo; sem argumento/opção de senha (`--password` não existe); senha nunca na saída; e-mail existente (inclusive com maiúsculas) recusado **sem promover nem alterar** o usuário; mesmas regras de e-mail/senha; confirmação divergente e `ADMIN_PASSWORD` ausente falham sem criar conta; não há rota HTTP que crie administrador.
- **T064** `UserService::createAdmin` → `UserRepository::createAdmin` (`create`/`createAdmin` compartilham `persist`, com a tradução da unicidade e o *savepoint* da US-01) e `app/Console/Commands/CreateAdminCommand.php` (`reservafacil:create-admin {email} {--name=}`; usa `EmailNotTakenRule` no `Validator`; sem queries no comando; sem seeder).
- **T065–T068** testes escritos antes do código (73 falhas iniciais): `CadastroDeEspacoTest`, `EdicaoDeEspacoTest`, `DesativacaoPreservaReservasTest`, `AlteracaoDeHorarioTest`.
- **T069/T070** `StoreSpaceRequest`, `UpdateSpaceRequest` (cita `spaces.name/description/capacity/opening_time/closing_time/is_active`). `capacity`: `integer:strict`, `min:1`, `max:2147483647` (limite da coluna `integer`); horários `date_format:H:i` e `after:opening_time`; `is_active` `boolean:strict`; `name`/`description` rejeitam o byte NUL (PostgreSQL não o aceita em texto → seria 500).
- **T071** `SpaceNotFoundException` (404 `not_found`) e `SpaceHoursConflictException` (409 `space_hours_conflict`).
- **T072** `SpaceRepository`: `create` (sempre ativo), `findById`, `updateUnderLock` (transação + `SELECT … FOR UPDATE` da linha + *guard* do Service + gravação). Mesmo padrão a reutilizar na criação de reservas (R2).
- **T073** `ReservationRepository::existsConfirmedOutsideHours`: confirmadas, `ends_at > agora`, hora **local** (`AT TIME ZONE` de `America/Fortaleza`) de início < abertura ou de fim > fechamento. O instante vai como **string `Y-m-d H:i:s.uP` em UTC** (Query Builder não usa o `$dateFormat`; decisão da Fase 3).
- **T074** `SpaceService::create/update`: o *guard* roda sob o lock, mescla os valores atuais com os enviados, valida abertura < fechamento (422 em `closing_time`), pula a checagem se o horário não mudou, lê "agora" no `BusinessClock` **depois** do lock e lança 409 se houver conflito. Desativar só altera `is_active`.
- **T075** `SpaceResource`; **T076** `SpaceController::store/update` (finos) e rotas `POST spaces`, `PATCH spaces/{space}` sob `auth:sanctum` + `admin`.
- **T077** execução abaixo.

## Decisões de implementação
- **Id da rota:** `whereNumber('space')` e validação do intervalo por `App\Support\RouteId::parse` **antes** da conversão para inteiro (ver ajustes); sem *route-model binding*.
- **`is_active` no cadastro** é ignorado (o espaço sempre nasce ativo, CA-03.1).
- **PATCH vazio** (`{}`) é aceito e devolve o espaço sem alteração.
- **NUL nas pontas** de `name`/`description` é aparado pelo `TrimStrings` do framework (como na US-02); no meio do texto é rejeitado.

## Verificações
- `sail pest tests/Feature/Spaces`: **118 testes, 471 asserções, verdes**; `tests/Feature/Console`: **15 testes, 46 asserções, verdes** (números finais, após os ajustes da revisão).
- `sail pest` completo: **250 testes, 1007 asserções, verdes**; guarda confirmou `reserva_facil_test`; só PostgreSQL.
- `sail pint --test`: verde.
- *Mutação:* sem `lockForUpdate()` o teste de ordem trava→verifica→grava **falha**; trocando o fuso local por `UTC` na consulta, 5 testes **falham**. Restaurados, passam.
- Varredura de `::query(`, `DB::`, `->save(`, `::create(`, `lockForUpdate`, `createToken`, `->delete(`, `->where(` em `app/Http`, `app/Services`, `app/Rules`, `app/Console`, `app/Support`: só a chamada `->update(` ao **Service** no Controller (não é persistência direta).
- Banco `reserva_facil` (desenvolvimento): 0 usuários e 0 espaços.
- Rotas de negócio da fase: `POST api/spaces`, `PATCH api/spaces/{space}`; nenhuma rota de exclusão (`DELETE` → 405).

## Matriz de cobertura
| Critério | Testes |
|---|---|
| CA-03.1 | admin cria espaço (201) com/sem/nula descrição; nasce ativo mesmo com `is_active:false` enviado; limites (capacidade 1, 00:00–23:59) |
| CA-03.2 | 26 entradas inválidas (nome ausente/vazio/longo/NUL/array; descrição NUL/array; capacidade ausente/0/negativa/decimal/`2.0` literal/texto/"8"/acima do limite/nula; abertura ausente, fechamento ausente, igual, posterior; horário malformado/`24:00`/segundos/texto/nulo) → 422 sem criar espaço |
| CA-03.3 | edição total e parcial; limpar descrição; desativar e reativar; PATCH vazio; inexistente/zero/não numérico/gigante → 404 padrão; 14 entradas inválidas → 422 e espaço inalterado |
| CA-03.4 / RN-12 | usuário comum → 403 `forbidden` em `POST` e `PATCH` sem efeito; sem token → 401; `DELETE` inexistente (405) |
| CA-03.5 / RN-02 | com reservas por *factory* (futura, em andamento, passada, cancelada), após `is_active=false` o banco mantém as 4 linhas **idênticas** (status, instantes, `cancelled_at`, `updated_at`); desativar+reativar idem; reservas de outro espaço intocadas |
| CA-03.6 / RN-05 | 409 `space_hours_conflict` (horário anterior mantido) ao fechar antes do fim de reserva futura, abrir depois do início, afetar reserva em andamento, alteração conjunta; aceita no limite exato, com reservas encerradas/canceladas, reserva que termina exatamente agora, outro espaço, ampliação; hora local ≠ UTC; capacidade/descrição/estado não aplicam a regra e **não alteram reservas**; ordem `FOR UPDATE` → consulta de reservas → `UPDATE`; 422 (não 409) para abertura ≥ fechamento |
| Constituição III / RN-12 / RN-13 | comando `reservafacil:create-admin` (ver T063); administrador não criável por HTTP |
| Pendente (por desenho) | a parte de CA-03.5 que exige criar reserva por endpoint (409 `space_inactive`) é verificada na Fase 7 (T078); o histórico pelo endpoint, na Fase 10 (T103) |

---

## Ajustes do Code Review da Fase 6

Testes escritos antes das correções (3 falhas iniciais: itens 2 e 3; o item 4 já se comportava como pedido).

1. **`CreateAdminCommand` sem fallback visível.** Os dois prompts usam `secret('Senha', false)` e `secret('Confirme a senha', false)`. Sem entrada oculta (exceção `RuntimeException` do Symfony) o comando falha de forma controlada (`Entrada oculta indisponível…`, código de saída de falha), sem exibir nem pedir a senha em texto visível e sem criar conta. `ADMIN_PASSWORD` em modo não interativo permanece. Testes: subclasse de teste que registra o argumento `$fallback` (esperado `[false]` na falha e `[false, false]` no sucesso) e simula terminal sem entrada oculta.
2. **Identificador da rota `PATCH /api/spaces/{space}`.** `whereNumber('space')` (restrição prevista no plano) + `App\Support\RouteId::parse(string): ?int`, que valida o intervalo sobre os dígitos **antes** da conversão: aceita `1` a `9223372036854775807` (sem limite arbitrário de 18 dígitos), recusa zero, vazio e acima do limite; o Controller continua fino (`RouteId::parse($space) ?? throw new SpaceNotFoundException`), recebe `string` (a conversão `int` de um número gigante seria `TypeError`/500) e não usa *route-model binding*. Testes: espaço existente com id de 19 dígitos (`9223372036854775000`) é atualizado (200); `9223372036854775807` → 404 quando inexistente e 200 depois de criado; `9223372036854775808`, 20 dígitos, 26 dígitos, `0`, `0000`, `-1`, `1.5`, `1e3`, `abc` → 404 no formato padrão, nunca 500.
3. **`SpaceRepository::create`** força `is_active = true` (`array_merge($attributes, ['is_active' => true])`), mesmo com `is_active=false` nos atributos; teste direto no Repository, mantido o teste do cadastro por HTTP.
4. **Horários que não são texto** (`opening_time`/`closing_time` como array, objeto, inteiro, decimal, booleano, array vazio, e `null` no PATCH; combinações de abertura/fechamento): todos retornam 422 sem criar/alterar o espaço — já era o comportamento (`date_format:H:i` recusa não-texto), agora coberto por testes no cadastro e no PATCH.
5. **Resultados finais:** US-03 118 testes/471 asserções; comando administrativo 15/46; suíte completa **250 testes, 1007 asserções**, verdes; `sail pint --test` verde. Estratégia de concorrência, requisitos e histórias anteriores inalterados.
