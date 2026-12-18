# Evidência — US-04: Consulta de espaços (Fase 8, T089–T093)

## Implementação

| Camada | Arquivo | Conteúdo |
|--------|---------|----------|
| Repository | `app/Repositories/SpaceRepository.php` | `listAll()` e `listActive()` neutras, ordenadas por `name` (desempate por `id`); `findById()` já existente. Não conhecem perfis. |
| Service | `app/Services/SpaceService.php` | `list(User)` escolhe `listAll` (admin) ou `listActive` (comum); `show(User, id)` lança `SpaceNotFoundException` para inexistente, ou inativo para usuário comum (RN-12). |
| Controller | `app/Http/Controllers/Api/SpaceController.php` | `index` e `show` finos; `RouteId::parse` antes da conversão para int (intervalo positivo de bigint preservado). |
| Rotas | `routes/api.php` | `GET spaces` e `GET spaces/{space}` (`whereNumber`) sob `auth:sanctum`. |
| Resource | `SpaceResource` (reutilizado) | 7 campos do contrato; sem relacionamentos, reservas ou dados pessoais. |

Listagem sem paginação (`{"data": [...]}`), conforme a decisão técnica aprovada.

## Cobertura dos critérios de aceite (`tests/Feature/Spaces/ConsultaDeEspacosTest.php`)

| Critério | Testes |
|----------|--------|
| CA-04.1 | comum lista só ativos, ordenados por nome; admin lista todos; lista vazia; sem paginação (`page`/`per_page` ignorados, 62 itens); detalhe ativo (comum) |
| CA-04.2 | admin detalha inativo (200); comum → 404 para inativo, com corpo idêntico ao de inexistente (não revela existência); admin → 404 inexistente; ids `0`, `abc`, `-1`, `9223372036854775808`, 26 dígitos → 404 padronizado; `9223372036854775807` → 404 por inexistência (sem 500) |
| CA-04.3 | somente os 7 campos do contrato na lista e no detalhe (com reserva existente: nada de reservas/usuário/e-mail); 401 padronizado sem token e com token inválido nas duas rotas |
| RN-12 | cobertos pelos testes de visibilidade acima |

Tokens Sanctum reais emitidos pelo login (`tokenDeUsuario`, `tokenDeAdmin`).

## Resultados

- Testes US-04: 19 passando, 68 asserções (escritos antes da implementação: 17 falhavam).
- Suíte completa: 367 testes, 1501 asserções, todos passando.
- `sail pint --test`: aprovado.
- Varredura de camadas: nenhuma consulta/`DB::`/`where`/`save`/lock em Service ou Controller.
- Mutação: removida a regra "inativo → 404 para comum" no Service, 1 teste falha; restaurada, 19 passam.
- Banco de testes: `reserva_facil_test` (guarda de `TestCase`, só PostgreSQL).
- `route:list`: `GET api/spaces` → `index`, `GET api/spaces/{space}` → `show`.

Sem T094, Fase 9, commit ou push. Disponibilidade (US-05) não antecipada.
