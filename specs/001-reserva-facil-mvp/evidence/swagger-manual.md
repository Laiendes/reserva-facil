# Verificação manual — Swagger UI e fluxo do quickstart §5 (T155)

**Situação: aprovada com ressalva pelo responsável (Laiendes Santana). A T155 NÃO foi integralmente executada.**

## Decisão humana (Checkpoint 15)

O responsável realizou pessoalmente a verificação interativa da Swagger UI no navegador e aprovou o Checkpoint 15 **com ressalva**, considerando suficiente o conjunto: (a) a verificação manual abaixo, (b) as 17 chamadas HTTP do fluxo completo (seção "O que foi verificado") e (c) os 719 testes automatizados aprovados. Os demais passos do quickstart §5 na interface foram **expressamente dispensados** por ele; **não foram realizados**.

### Passos executados manualmente pelo responsável na Swagger UI (relato do responsável; sem tokens ou senhas)

| Item | Resultado relatado |
|---|---|
| Swagger UI em `http://localhost/api/documentation` | carregada corretamente; cinco grupos de operações e seção Schemas visíveis |
| Login de administrador e autorização Bearer | realizados |
| GET /me | 200, `role` admin |
| POST /spaces | 201, "Sala Aurora", ID 1, ativa |
| Cadastro de usuário comum pelo Swagger | realizado |
| Autenticação do usuário comum | realizada |
| POST /reservations | 201, reserva confirmada |
| Reserva sobreposta | 409, `reservation_conflict` |

### Passos do quickstart §5 dispensados na interface (NÃO executados na Swagger UI)

Dispensados por decisão do responsável; permanecem comprovados apenas pelas 17 chamadas HTTP e pelos testes automatizados, não pela interface:

- Passo 6: reserva adjacente (11:00–12:00) de B;
- Passo 7: cancelamento da reserva de A;
- Passo 8: consulta de disponibilidade após o cancelamento;
- Passo 9: tentativa de B de cancelar a reserva de A (403);
- Passo 10: usuário comum em `GET /admin/reservations` (403);
- Passo 11: listagem administrativa com `status=cancelled`;
- Passo 12: desativação do espaço e disponibilidade para administrador (409) e usuário comum (404).

(Os passos 1–5 foram percorridos pelo responsável apenas no trecho listado acima; nada além dele é declarado como realizado na interface.)


## O que foi verificado

- **UI acessível** em **`http://localhost/api/documentation`** (HTTP 200; título "ReservaFácil API"; aponta para `http://localhost/docs?api-docs.json`); JSON em `http://localhost/docs` (14 operações, 11 caminhos); ativos `swagger-ui-bundle.js` e `swagger-ui.css` servidos com 200.
- **Fluxo completo do quickstart §5** executado por HTTP real (os mesmos pedidos que o "Try it out" da UI envia, com `Authorization: Bearer`), contra a aplicação servida com `APP_ENV=testing` no banco isolado `reserva_facil_test` (servidor embutido do PHP em `127.0.0.1:8001` dentro do contêiner, encerrado ao final; tabelas truncadas depois, com a guarda `validarConexaoDeTestes()`). O administrador foi criado por `reservafacil:create-admin` com senha fictícia descartável; nenhum token ou senha foi impresso. Data de teste: 10 dias à frente do relógio local.
- Cada resposta foi conferida também contra a **documentação gerada**: o status obtido consta nas respostas documentadas da operação.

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
| 7 | A: PATCH /reservations/{id}/cancel (10–11) | 200 | 200 | sim | OK |
| 8 | B: GET /spaces/{id}/availability | 200, 10:00–11:00 em intervalo livre | 200, livre | sim | OK |
| 9 | B: cancelar reserva de A | 403 `forbidden` | 403 `forbidden` | sim | OK |
| 10 | Usuário comum: GET /admin/reservations | 403 `forbidden` | 403 `forbidden` | sim | OK |
| 11 | Admin: GET /admin/reservations?status=cancelled | 200, com responsável sem segredos | 200, com responsável | sim | OK |
| 12 | Admin: PATCH /spaces/{id} is_active=false | 200 | 200 | sim | OK |
| 12 | Admin: disponibilidade do espaço inativo | 409 `space_inactive` | 409 `space_inactive` | sim | OK |
| 12 | Usuário comum: disponibilidade do espaço inativo | 404 `not_found` | 404 `not_found` | sim | OK |

Na primeira execução do script, a verificação do passo 8 estava estrita demais (esperava o intervalo livre exatamente 10:00–11:00, mas o cancelamento o funde ao intervalo contíguo 08:00–11:00); o critério foi corrigido para "10:00–11:00 contido em um intervalo livre", a base foi truncada e o fluxo reexecutado do zero, com 0 falhas.

## Parte interativa (histórico da limitação do ambiente)

Não consigo abrir um navegador nem interagir com o botão **Authorize** e o "Try it out" da Swagger UI. Por isso a parte interativa ficou com o responsável (resultado e dispensas na seção "Decisão humana" acima). Originalmente o responsável deveria abrir `http://localhost/api/documentation`, autenticar com Bearer (token obtido por `POST /login`, sem colar tokens reais em capturas) e percorrer o fluxo acima na interface, para atender o SC-005.
