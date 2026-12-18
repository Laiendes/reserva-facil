# Evidência — US-09: Listagem administrativa de reservas (Fase 12, T119–T126)

## Implementação

| Camada | Arquivo | Conteúdo |
|--------|---------|----------|
| Form Request | `app/Http/Requests/AdminListReservationsRequest.php` | `space_id` (inteiro 1..bigint, existente via `SpaceRepository::findById`), `status` (`Rule::enum(ReservationStatusEnum)`), `from`/`to` (`Y-m-d` estrito, `required_with` um do outro, `from ≤ to`; datas passadas permitidas), `page` 1..2147483647 e `per_page` 1..100 (padrão 15). Cita `reservations.space_id` e `reservations.status` (data-model.md). |
| Repository | `ReservationRepository::paginateAdmin(filters, page, perPage)` | Todas as reservas (qualquer dono, status ou estado do espaço); filtros opcionais combinados por E; período por interseção `starts_at < fim_exclusivo AND ends_at > início_inclusivo`, com bindings como texto UTC `Y-m-d H:i:s.uP`; `with(['space', 'user:id,name,email'])`; ordem `starts_at DESC, id DESC`. |
| Service | `ReservationService::adminList` | `BusinessClock::dayBounds`: período local inclusivo vira `[início do dia de from, início do dia seguinte a to)` em UTC e delega ao Repository. |
| Resources | `AdminReservationResource`, `AdminReservationCollection` | Campos de `ReservationResource` + `user {id, name, email}`; `data` + `meta` (sem `links`); sem consultas. |
| Controller / rota | `AdminReservationController::index`, `routes/api.php` | `GET admin/reservations` dentro de `auth:sanctum` + `admin` (URL final `GET /api/admin/reservations`). |

A listagem pessoal da US-07 não foi alterada. Ordenação da listagem administrativa: `starts_at DESC, id DESC` (decisão técnica aprovada no Checkpoint 12; ver abaixo).

## Cobertura dos critérios de aceite

| Critério | Testes |
|----------|--------|
| CA-09.1 | todos os usuários e espaços, inclusive canceladas, passadas e espaço inativo; `user` só com `id/name/email` (sem `password`/`token`/`remember`/`role`) e `space {id,name}`; paginação com `meta` exata, sem `links`; padrão 15; `page` 2147483647; 6 casos de paginação inválida → 422; lista vazia 200; sem N+1 (mesmo nº de consultas com 2 e 12 reservas, dois usuários e dois espaços); a lista pessoal segue só com as do próprio admin e sem `user` |
| CA-09.2 | filtros isolados (espaço, status, período) e combinados por E (duplos e triplos, inclusive combinação sem resultado); paginação com filtros e `total` filtrado; espaço inativo pode ser filtrado |
| CA-09.3 | período inclusivo em calendário local (reserva 21:30–22:30 locais, que em UTC cai no dia seguinte); interseção (começa antes, termina depois, termina exatamente no início de `from` → fora, começa exatamente no fim exclusivo → fora); períodos passados aceitos; sem correspondência → 200 vazio; 21 casos de 422 (só um limite, invertidas, inexistentes, formato, horário, vetor, `space_id` inexistente/zero/negativo/texto/decimal/acima de bigint/vetor, status inválido/maiúsculas/vetor); datas extremas válidas (`0001-01-01`, `9999-12-31`) sem 500; bindings dos limites como `2027-01-20 03:00:00.000000+00:00` e `2027-01-21 03:00:00.000000+00:00` |
| CA-09.4 | usuário comum → 403 `forbidden` sem vazar dados; sem token e token inválido → 401; administrador não cancela reserva alheia (403, registro intacto); só GET (405 nos demais métodos) |

Tokens Sanctum reais; reservas por factory.

## Resultados

- Testes US-09: 54 passando, 240 asserções (`ListagemAdministrativaTest` 19 execuções, `FiltrosAdministrativosTest` 35); escritos antes da implementação (52 falhavam).
- Suíte completa: 545 testes, 2248 asserções, todos passando.
- `sail pint --test`: aprovado.
- Varredura de camadas: nenhuma consulta/`DB::`/`where`/`save`/`update`/`load`/lock em Service, Controller ou Resource.
- Mutações (restauradas; 54 passam ao final): sem `eager load` de `user` = 1 falha; fim do período inclusivo em vez do dia seguinte = 5; `ends_at > ` → `>=` = 1; sem o middleware `admin` = 1.
- Banco de testes: `reserva_facil_test` (guarda do `TestCase`, só PostgreSQL).

## Rotas (`sail artisan route:list`)

**14 operações de negócio, todas sob `/api`, sem `/api/api` e sem rotas de exemplo:**

| # | Método | URL |
|---|--------|-----|
| 1 | POST | `/api/register` |
| 2 | POST | `/api/login` |
| 3 | GET | `/api/me` |
| 4 | POST | `/api/logout` |
| 5 | GET | `/api/spaces` |
| 6 | GET | `/api/spaces/{space}` |
| 7 | POST | `/api/spaces` |
| 8 | PATCH | `/api/spaces/{space}` |
| 9 | GET | `/api/spaces/{space}/availability` |
| 10 | POST | `/api/reservations` |
| 11 | GET | `/api/reservations` |
| 12 | GET | `/api/reservations/{reservation}` |
| 13 | PATCH | `/api/reservations/{reservation}/cancel` |
| 14 | GET | `/api/admin/reservations` |

**Rotas auxiliares do framework/Swagger (fora da contagem):** `GET /up`, `GET /sanctum/csrf-cookie`, `GET|PUT /storage/{path}`, `GET /api/documentation`, `GET /docs`, `GET /docs/asset/{asset}`, `GET /api/oauth2-callback`.

## Divergências do plano

- Nenhuma. A ordenação `starts_at DESC, id DESC` era um ponto em aberto do plano e foi aprovada no Checkpoint 12 (ver abaixo).

Sem T127, Fase 13, testes da Fase 14, commit ou push.

## Decisão técnica aprovada e ajustes do Code Review do Checkpoint 12

- **Ordenação administrativa `starts_at DESC, id DESC`**: aprovada formalmente por Laiendes Santana. Registrada em `research.md` (R7, decisões técnicas aprovadas), em `plan.md` (decisão 11) e na descrição da resposta 200 de `GET /admin/reservations` em `contracts/openapi.yaml`. A consulta do Repository não foi alterada.

| # | Ajuste | Resultado |
|---|--------|-----------|
| 1 | Ano 0000 em `AdminListReservationsRequest` | Testes escritos antes da correção (`from=0000-01-01&to=2027-01-20` e `from=0000-01-01&to=0000-01-02`, mais o caso só com `to`) **falharam com 500**: `date_format:Y-m-d` aceita o ano 0000 e o PostgreSQL rejeita o binding (`date/time field value out of range`, SQLSTATE 22008). Corrigido com validação explícita de calendário nos dois campos (`checkdate()`, que só aceita anos de 1 a 32767), mantendo as demais regras. Agora 422 com erro em `from` (e em `to` quando for o inválido, ou nos dois quando ambos são). `0001-01-01` e `9999-12-31` continuam aceitos (teste de datas extremas inalterado e verde). |
| 2 | Ordenação aprovada | Registrada nos artefatos acima. |

## Resultados finais

- Testes US-09: 57 passando, 254 asserções.
- Suíte completa: 548 testes, 2262 asserções, todos passando.
- `sail pint --test`: aprovado.
- Repositories, Services, Controllers e Resources não foram alterados neste ajuste; a única mudança de código é a validação do Form Request.

Sem T127, Fase 13, testes da Fase 14, commit ou push.
