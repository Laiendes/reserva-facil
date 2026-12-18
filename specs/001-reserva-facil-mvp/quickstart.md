# Quickstart de Validação — ReservaFácil MVP

**Plano**: [plan.md](./plan.md) · **Contrato**: [contracts/openapi.yaml](./contracts/openapi.yaml) · **Dados**: [data-model.md](./data-model.md)

Guia para **validar** a feature depois de implementada (não para implementá-la). Os comandos ainda **não foram executados**; devem ser confirmados e ajustados na implementação. Execute tudo no **Ubuntu/WSL**, dentro do repositório, e use o Sail para PHP/Composer/Artisan após o scaffold.

## 1. Pré-requisitos

- WSL2 + Ubuntu, Git, Docker Desktop com integração WSL, PHP 8.5 e Composer 2 no WSL (apenas para o scaffold inicial).
- Portas livres (ajustar `APP_PORT` e `FORWARD_DB_PORT` se necessário). Não apagar volumes sem autorização.

## 2. Subir o ambiente

```bash
./vendor/bin/sail up -d
./vendor/bin/sail ps                      # pgsql deve estar "healthy"
./vendor/bin/sail php -v                  # 8.5.x
./vendor/bin/sail artisan --version       # Laravel 13.x
```

Banco de teste (uma vez; só se o volume já existia antes do script de init):

```bash
docker compose exec pgsql psql -U sail -d postgres -c 'CREATE DATABASE reserva_facil_test;'
```

## 3. Preparar o banco de demonstração e o administrador

```bash
./vendor/bin/sail artisan migrate         # NUNCA migrate:fresh no banco de demonstração
./vendor/bin/sail artisan reservafacil:create-admin admin@example.test --name="Admin Demo"
```
O comando solicita a **senha em prompt oculto** (e a confirmação), de modo que ela não aparece na tela, no histórico do terminal nem em argumentos de processo. Use um terminal interativo (TTY).

Somente para automação não interativa (por exemplo, scripts de CI controlados), existe a variável `ADMIN_PASSWORD`; **não** a digite na linha de comando de uso manual, pois o valor ficaria no histórico do shell. Nunca versionar senhas.

## 4. Verificações automatizadas (evidência para a convergência)

A **documentação OpenAPI deve ser gerada antes** da suíte, porque o teste de contrato lê `storage/api-docs/api-docs.json`:

```bash
./vendor/bin/sail pint --test
./vendor/bin/sail artisan l5-swagger:generate     # 1º: gera api-docs.json
./vendor/bin/sail artisan test                    # suíte completa (Feature, Unit, Arch, Contrato, Meta, Concurrency)
./vendor/bin/sail artisan test --group=concurrency  # opcional: somente concorrência real
```
Esperado: Pint sem diferenças; documentação gerada sem erros; todos os testes verdes; os testes de concorrência (processos independentes, banco `reserva_facil_test`) confirmam 201/409 e **uma única** reserva confirmada por intervalo disputado.

## 5. Cenário de demonstração (Swagger UI)

Abrir `http://localhost/api/documentation`, usar **Authorize** com o token Bearer (sem colar tokens reais em capturas). Use uma **data futura real**.

| # | Ação | Resultado esperado | Critérios |
|---|---|---|---|
| 1 | Login do admin | 200 + token | CA-02.1 |
| 2 | `POST /spaces` Sala 08:00–18:00, capacidade 8 | 201, ativa | CA-03.1 |
| 3 | `POST /register` usuários A e B; login de ambos | 201 / 200 | CA-01.1, CA-02.1 |
| 4 | A: `POST /reservations` 10:00–11:00 (offset -03:00) | 201 confirmada | CA-06.1 |
| 5 | B: `POST /reservations` 10:30–11:30 | 409 `reservation_conflict` | CA-06.4 |
| 6 | B: `POST /reservations` 11:00–12:00 | 201 (adjacência) | CA-06.5 |
| 7 | A: `PATCH /reservations/{id}/cancel` (reserva 10–11) | 200 `cancelled` | CA-08.1 |
| 8 | B: `GET /spaces/{id}/availability?date=…` | 10:00–11:00 livre | CA-05.2, CA-08.2 |
| 9 | B: tentar cancelar reserva de A | 403 | CA-08.3 |
| 10 | Usuário comum: `GET /admin/reservations` | 403 | CA-09.4 |
| 11 | Admin: `GET /admin/reservations?status=cancelled` | lista com responsável | CA-09.1, CA-09.2 |
| 12 | Admin: `PATCH /spaces/{id}` `is_active=false`; depois disponibilidade (admin) | 409 `space_inactive`; usuário comum: 404 | CA-05.4 |

A tentativa **sequencial** via Swagger **não** é o teste de concorrência; a evidência da concorrência é o teste automatizado do passo 4.

## 6. Critério de pronto desta validação

Passos 4 e 5 concluídos sem falhas, matriz de convergência (`/speckit-converge`) sem lacuna e aprovação de Laiendes Santana.
