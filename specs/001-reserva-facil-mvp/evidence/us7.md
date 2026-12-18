# Evidência — US-07: Listar e consultar minhas reservas (Fase 10, T103–T109)

## Implementação

| Camada | Arquivo | Conteúdo |
|--------|---------|----------|
| Form Request | `app/Http/Requests/ListReservationsRequest.php` | `page` (inteiro ≥ 1) e `per_page` (1–100, padrão 15, de `config/reservafacil.php`). O proprietário nunca é parâmetro. |
| Exceções | `ReservationNotFoundException` (404 `not_found`), `ReservationForbiddenException` (403 `forbidden`) | Padrão `DomainException` existente. |
| Repository | `app/Repositories/ReservationRepository.php` | `paginateByUser(userId, page, perPage)`: filtra por `user_id`, qualquer status, `starts_at DESC, id DESC`, `with('space')`; `findWithSpace(id)` com a relação carregada. |
| Service | `app/Services/ReservationService.php` | `listMine(actor, page, perPage)` usa só `$actor->id` (admin incluído); `showMine(actor, id)`: inexistente → 404; de outro proprietário → 403, para qualquer perfil. |
| Resource | `ReservationResource` (reutilizado), `ReservationCollection` (novo) | Coleção com `data` + `meta {current_page, per_page, total, last_page}` e sem `links`, como no contrato; sem consultas. |
| Controller / rotas | `ReservationController::index/show`, `routes/api.php` | `GET reservations` e `GET reservations/{reservation}` (`whereNumber`) sob `auth:sanctum`; `RouteId::parse` antes da conversão para int. |

## Cobertura dos critérios de aceite (`tests/Feature/Reservations/MinhasReservasTest.php`)

| Critério | Testes |
|----------|--------|
| CA-07.1 / RN-10 | `page=2147483647` aceito (lista vazia) e `2147483648` → 422; só as próprias, confirmadas e canceladas, futuras e passadas; admin lista só as suas; `user_id`/`owner_id` na query ignorados; ordem `starts_at DESC` com desempate `id DESC`; `page`/`per_page` + `meta` exata; padrão 15 e máximo 100; 10 casos de paginação inválida → 422; sem N+1 (mesmo nº de consultas com 2 e 12 reservas); 401 |
| CA-07.2 | detalhe de reserva própria (campos e `-03:00`), cancelada (com `cancelled_at`), e do admin para as suas |
| CA-07.3 | reserva de outro (confirmada e cancelada) → 403 `forbidden` para comum e admin, sem vazar dados |
| CA-07.4 | lista vazia → 200 (`data: []`, `total 0`); página além da última → 200 vazia; inexistente → 404 `not_found`; ids `0`, `abc`, `-1`, `9223372036854775808`, 26 dígitos e `9223372036854775807` → 404 sem 500 |
| CA-03.5 (histórico pelo endpoint) | espaço desativado via `PATCH /api/spaces/{id}` por admin; lista e detalhe continuam trazendo as reservas, com o espaço |

Tokens Sanctum reais; reservas por factory (inclusive `cancelled`).

## Resultados

- Testes US-07 na implementação inicial: 33 passando, 170 asserções (escritos antes do código; 26 falhavam). Totais finais após o Code Review: ver "Resultados finais".
- `sail pint --test`: aprovado.
- Varredura de camadas: nenhuma consulta/`DB::`/`where`/`save`/`load`/lock em Service, Controller, Resource ou Request.
- Mutações (restauradas depois): sem a checagem de proprietário → 1 teste falha; sem o filtro `user_id` → 4 falham; sem `with('space')` → o teste de N+1 falha.
- Banco de testes: `reserva_facil_test` (guarda do `TestCase`, só PostgreSQL).
- `route:list`: `GET api/reservations` → `index`; `GET api/reservations/{reservation}` → `show`.

## Decisões técnicas aprovadas (Checkpoint 10)

- **Limite de `page` = 2147483647**: aprovado formalmente por Laiendes Santana como proteção técnica contra valores excessivos (evita estouro do `OFFSET` do PostgreSQL, que geraria 500). Acima disso → 422 no campo `page`. Registrado em `research.md` (R7, decisões técnicas aprovadas), em `plan.md` (contrato de paginação e decisão 10) e sincronizado em `contracts/openapi.yaml` (`Page` com `maximum: 2147483647`). Nenhum outro requisito ou contrato foi alterado.
- Reserva de outro proprietário responde 403 (e não 404), conforme CA-07.3 e o contrato; o corpo não revela dados da reserva.

## Ajustes do Code Review do Checkpoint 10

| # | Ajuste | Resultado |
|---|--------|-----------|
| 1 | Aprovação do limite de `page` | Formalizada (ver acima); deixou de ser divergência. |
| 2 | Sincronização dos artefatos | `research.md`, `plan.md` e `openapi.yaml` atualizados apenas neste ponto. |
| 3 | Dois testes novos (CA-07.1, CA-07.4) | `page=2147483647&per_page=100` → 200, `data: []`, `meta.total` 1; `page=2147483648` → 422 com erro em `page`. |

## Resultados finais

- Testes US-07: 35 passando, 180 asserções.
- Suíte completa: 454 testes, 1866 asserções, todos passando.
- `sail pint --test`: aprovado.
- Repositories, Services e Controllers não foram alterados neste ajuste.

Sem T110, Fase 11 (cancelamento), US-09, commit ou push.
