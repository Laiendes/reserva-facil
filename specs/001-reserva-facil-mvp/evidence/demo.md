# Evidência — Fase 17 / T163: roteiro de demonstração (quickstart §5)

Executado em 2026-12-18 com **dados fictícios** e data futura real (hoje + 10 dias, fuso America/Fortaleza), por HTTP real (os mesmos pedidos que a Swagger UI envia), contra a aplicação servida com `APP_ENV=testing` no banco isolado `reserva_facil_test` (servidor embutido do PHP em `127.0.0.1:8001` no contêiner do Sail, encerrado ao final; tabelas truncadas depois, com a guarda `validarConexaoDeTestes()`). O administrador foi provisionado pelo comando local `reservafacil:create-admin` (senha fictícia descartável por variável de ambiente). **Nenhum token ou senha é reproduzido aqui.** Nada foi executado no banco de desenvolvimento.

Cada status foi comparado com o esperado do quickstart e com as respostas documentadas em `api-docs.json`.

| Passo | Ação | Esperado | Obtido | Status documentado | Resultado |
|---|---|---|---|---|---|
| 1 | Login do admin | 200 | 200 | sim | OK |
| 2 | POST /spaces Sala 08:00–18:00, capacidade 8 | 201 | 201 | sim | OK |
| 3 | POST /register usuário A | 201 | 201 | sim | OK |
| 3 | Login do usuário A | 200 | 200 | sim | OK |
| 3 | POST /register usuário B | 201 | 201 | sim | OK |
| 3 | Login do usuário B | 200 | 200 | sim | OK |
| 4 | A: POST /reservations 10:00–11:00 | 201 | 201 | sim | OK |
| 5 | B: POST /reservations 10:30–11:30 | 409 `reservation_conflict` | 409 `reservation_conflict` | sim | OK |
| 6 | B: POST /reservations 11:00–12:00 (adjacência) | 201 | 201 | sim | OK |
| 7 | A: PATCH /reservations/{id}/cancel (10–11) | 200 `cancelled` | 200, `cancelled` | sim | OK |
| 8 | B: GET /spaces/{id}/availability | 10:00–11:00 livre | 200, 10:00–11:00 contido em intervalo livre | sim | OK |
| 9 | B: cancelar reserva de A | 403 | 403 `forbidden` | sim | OK |
| 10 | Usuário comum: GET /admin/reservations | 403 | 403 `forbidden` | sim | OK |
| 11 | Admin: GET /admin/reservations?status=cancelled | 200, com responsável | 200, responsável sem segredos | sim | OK |
| 12 | Admin: PATCH /spaces/{id} is_active=false | 200 | 200 | sim | OK |
| 12 | Admin: disponibilidade do espaço inativo | 409 `space_inactive` | 409 `space_inactive` | sim | OK |
| 12 | Usuário comum: disponibilidade do espaço inativo | 404 | 404 `not_found` | sim | OK |

**Resultado: 17 chamadas, 0 falhas.**

## Limite quanto ao SC-005
O SC-005 fala em completar o fluxo "usando apenas a documentação interativa". Esta evidência é do **fluxo completo por HTTP automatizado**. Na interface da Swagger UI, o responsável executou manualmente apenas parte do fluxo (T155, aprovada com ressalva, ver `swagger-manual.md`) e **dispensou expressamente** os demais passos; estes **não** são declarados como manualmente executados.
