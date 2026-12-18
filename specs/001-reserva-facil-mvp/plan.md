# Implementation Plan: ReservaFácil — MVP de gestão de espaços e reservas

**Branch**: `feature/reserva-facil-mvp` (diretório da feature: `specs/001-reserva-facil-mvp`) | **Date**: 2026-12-17 | **Spec**: [spec.md](./spec.md) (Approved)

**Status**: Approved — aprovado por Laiendes Santana. Nenhum código foi escrito e nenhuma dependência foi instalada.

## Summary

API REST JSON, sem frontend, para uma única organização, cobrindo as 9 histórias (US-01 a US-09) e os 42 critérios aprovados. O requisito dominante é que **reservas confirmadas do mesmo espaço nunca se sobreponham, nem sob concorrência**.

Abordagem técnica (justificada em [research.md](./research.md)):

- **Laravel 13 / PHP 8.5 / PostgreSQL 17**, Sanctum (Bearer), Pest 5, Pint, Sail, L5-Swagger, GitHub Actions.
- **Camadas**: Route → Middleware → Form Request → Controller → Service → Repository → PostgreSQL, com API Resource na saída; classes concretas; **somente os Repositories acessam dados**.
- **Concorrência em duas camadas no PostgreSQL**: (1) lock `FOR UPDATE` da linha do espaço + revalidação dentro da transação, compartilhado por criação de reserva e por alterações de horário/estado do espaço; (2) restrição de exclusão `EXCLUDE USING gist` sobre `(space_id, tstzrange(starts_at, ends_at, '[)'))` para reservas confirmadas, como garantia final do invariante.
- **Tempo**: `timestamptz` em UTC; regras de calendário no fuso America/Fortaleza; entrada ISO 8601 com offset explícito.
- **Testes**: Pest em PostgreSQL real, banco isolado `reserva_facil_test`, testes de arquitetura que impõem as camadas, e teste de concorrência com **processos PHP independentes**.
- **Entregáveis do plano**: [research.md](./research.md), [data-model.md](./data-model.md), [contracts/openapi.yaml](./contracts/openapi.yaml), [quickstart.md](./quickstart.md).

## Technical Context

**Language/Version**: PHP 8.5; Laravel 13 (≥ 13.23, exigido pelo plugin Pest 5)

**Primary Dependencies**: laravel/framework, laravel/sanctum (via `install:api`), darkaonline/l5-swagger ^12.0, pestphp/pest ^5.0 + pestphp/pest-plugin-laravel ^5.0, laravel/pint (dev), laravel/sail (dev). Nenhuma outra dependência (sem Redis, UI ou starter kit). Versões efetivas serão registradas na implementação.

**Storage**: PostgreSQL 17 (`postgres:17-alpine`, tag fixada), extensão `btree_gist`. Bancos: `reserva_facil` (dev/demonstração) e `reserva_facil_test` (testes), no mesmo servidor, isolados.

**Testing**: Pest 5 (Feature, Unit, Arch, Concurrency com processos filhos); Pint em modo `--test`; verificação da OpenAPI gerada.

**Target Platform**: contêineres Linux via Docker Compose/Sail (desenvolvimento em WSL2 Ubuntu); CI em GitHub Actions (ubuntu).

**Project Type**: web-service (API REST), projeto único Laravel na raiz do repositório.

**Performance Goals**: não há meta de carga (spec: sem SLA/carga arbitrária). Indicador técnico: consultas de sobreposição e disponibilidade usam o índice GiST/`(space_id, starts_at)`; listagens de reservas paginadas.

**Constraints**: sem sobreposição sob concorrência (RN-06/RN-09); Services sem queries; Repositories exclusivos para dados; banco de teste isolado e PostgreSQL real; sem credenciais no Git; Swagger UI só em ambientes autorizados; escopo estritamente o da spec.

**Scale/Scope**: uma organização; 14 endpoints, 3 tabelas de negócio (+ tokens Sanctum), 9 histórias.

## Constitution Check

*GATE: aprovado antes da Phase 0 e reavaliado após o desenho da Phase 1.*

| Princípio | Verificação | Resultado |
|---|---|---|
| I. Escopo e revisão humana | Somente os 14 endpoints das 9 histórias; sem exclusão física; sem frontend; plano para na revisão; sem commit | ✅ |
| II. SRP / camadas | Fluxo Route→Middleware→FormRequest→Controller→Service→Repository→Resource; Services sem Eloquent/DB; transações e locks nos Repositories (guard-closure, R2); Models sem lógica de negócio; Resources sem queries; sem route-model-binding implícito; Pest Arch impõe as fronteiras | ✅ |
| III. Integridade e segurança | Lock de linha + revalidação + restrição de exclusão; mudanças de espaço compartilham o lock; Sanctum; `role`/`user_id` proibidos na entrada; login limitado; logout revoga só o token corrente; senha com hash; sem vazamento de dados pessoais na disponibilidade | ✅ |
| IV. Convenções | Código em inglês, `UserRoleEnum`/`ReservationStatusEnum`; testes em português; status 200/201/204/401/403/404/409/422/429; formato de erro único; paginação em listagens de reservas; fuso America/Fortaleza e offset explícito | ✅ |
| V. Testes e qualidade | Pest por CA; concorrência real com processos independentes em PostgreSQL; banco `reserva_facil_test` isolado, com guarda de nome exato; Pint `--test`; Swagger gerado; CI com lockfile, PostgreSQL saudável | ✅ |
| VI. Governança e término | Artefatos preservados; `/speckit-converge` apenas como apoio; aprovação humana | ✅ |

**Reavaliação pós-design (Phase 1)**: sem violações. As decisões técnicas que interpretam a spec foram aprovadas por Laiendes Santana e estão registradas em [research.md](./research.md) (R3, R4, R7) e em "Decisões Técnicas Aprovadas" abaixo.

## Arquitetura

### Camadas e responsabilidades

| Camada | Classes | Faz | Não faz |
|---|---|---|---|
| Rotas/Middleware | `routes/api.php`; middleware `admin`; limitador `login` | Roteamento, `auth:sanctum`, perfil (403), rate limit (429) | Regras de negócio |
| Form Requests | `RegisterRequest`, `LoginRequest`, `StoreSpaceRequest`, `UpdateSpaceRequest`, `AvailabilityRequest`, `StoreReservationRequest`, `ListReservationsRequest`, `AdminListReservationsRequest` | Formato, obrigatoriedade, **ausência obrigatória** das chaves `role`, `is_admin` (cadastro) e `user_id` (reserva) pela regra `missing`, que rejeita a presença mesmo com `null`/vazio, ISO 8601 com offset, paginação/filtros; existência/unicidade via Repository (`EmailNotTakenRule`, filtro `space_id`) | Conflito de reserva, regras temporais de negócio |
| Controllers | `AuthController`, `SpaceController`, `AvailabilityController`, `ReservationController`, `AdminReservationController` | Orquestrar: Request validado → Service → Resource | Queries, regras |
| Services | `AuthService`, `UserService`, `SpaceService`, `AvailabilityService`, `ReservationService` | Regras (RN-01…RN-14), autorização de domínio (proprietário), tempo via `BusinessClock`, montagem de disponibilidade, *guards* para operações atômicas; **decidem quando** emitir/revogar token e chamam o Repository; usam Models **apenas como tipos de dados** já carregados | Eloquent/Query Builder/`DB`; consultas, persistências, carregamento de relações, transações/locks; `createToken`/`currentAccessToken()->delete()`; qualquer chamada de consulta/persistência sobre Models |
| Repositories | `UserRepository`, `SpaceRepository`, `ReservationRepository` | **Todo** acesso a dados acionado pela aplicação: leituras/escritas, **emissão e revogação de tokens Sanctum** (`issueToken`, `revokeCurrentToken`), eager loading, transações, `FOR UPDATE`, cancelamento condicional atômico, tradução de `23P01`/unicidade | Regras de negócio |
| Models | `User`, `Space`, `Reservation` | Relações, casts (Enums, datas), fillable; trafegam entre camadas como **tipos de dados** | Consultas de negócio |
| Resources | `UserResource`, `SpaceResource`, `ReservationResource`, `AdminReservationResource` (+ coleções paginadas) | Serialização (datas ISO 8601 `-03:00`) | Disparar queries |
| Apoio | `BusinessClock`, `AvailabilityCalculator` (puros), exceções de domínio, comando `reservafacil:create-admin`, `app/OpenApi/*` | Tempo/intervalos; formato de erro único; provisionamento; documentação | Acesso a dados (o comando usa o Service) |

### Endpoints e contratos

Mantidos os 14 caminhos propostos no README (sem ajustes). Contrato completo em [contracts/openapi.yaml](./contracts/openapi.yaml).

| Método e rota | Perfil | História | Sucesso | Erros relevantes |
|---|---|---|---|---|
| POST /api/register | público | US-01 | 201 | 422 |
| POST /api/login | público | US-02 | 200 | 401, 422, 429 |
| GET /api/me | autenticado | US-02 | 200 | 401 |
| POST /api/logout | autenticado | US-02 | 204 | 401 |
| GET /api/spaces | autenticado | US-04 | 200 | 401 |
| GET /api/spaces/{space} | autenticado | US-04 | 200 | 401, 404 |
| POST /api/spaces | admin | US-03 | 201 | 401, 403, 422 |
| PATCH /api/spaces/{space} | admin | US-03 | 200 | 401, 403, 404, 409, 422 |
| GET /api/spaces/{space}/availability?date= | autenticado | US-05 | 200 | 401, 404, 409, 422 |
| POST /api/reservations | autenticado | US-06 | 201 | 401, 409, 422 |
| GET /api/reservations | autenticado (próprias) | US-07 | 200 | 401, 422 |
| GET /api/reservations/{reservation} | autenticado (própria) | US-07 | 200 | 401, 403, 404 |
| PATCH /api/reservations/{reservation}/cancel | autenticado (própria) | US-08 | 200 | 401, 403, 404, 409 |
| GET /api/admin/reservations | admin | US-09 | 200 | 401, 403, 422 |

Formato de erro: `{ "message", "code", "errors"? }` (R7). Paginação: `page` (≥ 1, máx. 2147483647 — proteção técnica aprovada no Checkpoint 10; acima disso, 422), `per_page` (padrão 15, máx. 100), resposta com `data` + `meta`.

### Fluxos críticos (resumo)

**Criar reserva** (`ReservationService::create`):
1. Form Request valida formato (ISO 8601 + offset, segundos = 0) e rejeita a presença da chave `user_id` (`missing`, inclusive com `null`).
2. Service normaliza para o fuso local e executa as regras que **não** dependem do estado do espaço.
3. `ReservationRepository` abre a transação e trava a linha do espaço; o *guard* do Service verifica espaço existente (422 `space_id`), ativo (409 `space_inactive`), mesmo dia local, funcionamento e início ≥ agora (422), lendo o instante atual **depois** do lock.
4. Repository consulta sobreposição confirmada (`starts_at < fim AND ends_at > início`); se houver → conflito (409); senão `INSERT`. Violação `23P01` → o mesmo conflito.
5. Commit libera o lock; Resource serializa a reserva (relações já carregadas).

**Editar/desativar espaço** (`SpaceService::update`): `SpaceRepository::updateUnderLock` trava a mesma linha; o *guard* mescla valores, valida `abertura < fechamento` (422) e, se o horário mudou, rejeita (409) quando existirem reservas confirmadas com `ends_at > agora` fora do novo horário (consulta no `ReservationRepository` dentro da mesma transação); desativar apenas altera `is_active` e **preserva as reservas existentes** (CA-03.5). Em corrida com a criação: reserva confirmada primeiro → desativação a preserva; desativação primeiro → criação rejeitada com 409 `space_inactive`.

**Cancelar** (`ReservationService::cancel`): carrega reserva (404), verifica proprietário (403) e elegibilidade com o relógio da aplicação (409, determinístico em testes); em seguida chama `ReservationRepository::cancelIfEligible`, que — **inteiramente no Repository** — abre a transação, **trava a linha da reserva** (`FOR UPDATE`), **só então** lê o relógio real do banco (`clock_timestamp()`, uma única vez) e usa **esse mesmo instante** na condição `status='confirmed' AND starts_at > instante` e em `cancelled_at` do `UPDATE` (nunca `now()`, que é o início da transação; ver R14). Zero linhas (já cancelada, início já ocorrido ou corrida) → o Repository devolve vazio e o Service responde 409. Service não executa query, transação nem lock.

**Disponibilidade** (`AvailabilityService`): valida data (não passada, formato) → obtém espaço (404/409 conforme perfil e estado) → Repository traz reservas confirmadas que intersectam a janela → `AvailabilityCalculator` (puro) gera `occupied`/`free`; hoje: `início_livre = max(abertura, ceilToMinute(agora))`. Resposta sem dados pessoais.

### Autenticação, autorização e administrador inicial

- Sanctum Bearer. **Emissão e revogação de token são feitas pelo `UserRepository`**; o `AuthService` só decide quando. A resolução do token pelo guard `auth:sanctum` é funcionamento interno do framework, preservado. Logout revoga o token corrente; `throttle` de login 5/min por e-mail+IP.
- Perfil por middleware `admin` (403); proprietário no Service (403); chaves `role`/`is_admin` (cadastro) e `user_id` (reserva) **não podem estar presentes** (`missing`, inclusive `null`/vazio → 422).
- Administrador inicial: `reservafacil:create-admin` (senha por prompt oculto ou `ADMIN_PASSWORD`; sem seeder com credenciais; não promove usuário existente). Detalhes em R5.

## Estratégia de Testes (Pest)

| Camada de teste | Conteúdo | Cobertura |
|---|---|---|
| Feature | Pelo menos um teste por CA, descrição em português iniciando pelo ID (ex.: `CA-06.5: …`), organizado por história; variações por *datasets* | CA-01.1 … CA-09.4 |
| Unit | `AvailabilityCalculator`; `BusinessClock` (10:15:30→10:16:00; 10:15:00 igual; offsets; dia local); decisão de elegibilidade de cancelamento com `Carbon::setTestNow`, inclusive a fronteira `agora == início` | RN-03…RN-06, RN-11, RN-14, CA-05.x, CA-08.4 |
| Arch + varredura | Camadas (Controllers/Resources/Requests/Services sem `DB`/consultas diretas; Models só como tipos de dados nos Services/Controllers; consultas, persistências e tokens só em Repositories). A varredura distingue chamadas legítimas a Repositories (receptor terminado em `Repository`) de operações diretas do Eloquent (R9); Enums com sufixo `Enum`; Repository sem `now()`/`CURRENT_TIMESTAMP` no cancelamento e com uma única leitura de `clock_timestamp()` após o lock | Constituição II, IV |
| Concurrency | Processos independentes, pilha HTTP completa, barreira após `READY`, dados commitados, `reserva_facil_test` exato obrigatório, asserção de **exatamente** um 201 e os demais 409 nos conflitos, e do estado final; *backstop* da restrição com **duas conexões independentes** (R10) | CA-06.6, CA-08.4, RN-09, concorrência de estado/horário |
| Contrato | Toda rota `api/*` em `api-docs.json` (gerado **antes** da suíte) | Constituição V |
| Meta | Cada CA da especificação aparece em algum teste; nenhum ID inexistente é citado | Rastreabilidade; sem testes fora do escopo |

**Banco**: `reserva_facil_test` (PostgreSQL 17), guarda no `TestCase` que falha se o banco efetivo não for **exatamente** `reserva_facil_test` (não basta o sufixo `_test`), antes de qualquer migração, truncation ou operação destrutiva; `RefreshDatabase` nas suítes comuns e truncation com dados *commitados* na concorrência; `.env.testing` local não versionado; em CI, variáveis do serviço PostgreSQL. Detalhes em [research.md](./research.md) (R9, R10, R14).

### Matriz de cobertura de testes

Cada linha lista os **cenários** de teste (um `it` ou um *dataset* por cenário). Nenhum teste é criado para itens fora do escopo.

| História | Critério | Cenários |
|---|---|---|
| US-01 | CA-01.1 | cadastro válido cria conta com perfil comum; e-mail normalizado em minúsculas |
| | CA-01.2 | sem nome; sem e-mail; e-mail inválido; e-mail duplicado; duplicado com variação de maiúsculas; senha < 8; sem confirmação; nenhuma conta criada em cada caso |
| | CA-01.3 | chaves `role` e `is_admin` presentes com `"admin"`, `true`, `null`, `""`, `0` → 422 e nenhuma conta |
| | CA-01.4 | resposta sem senha/hash; senha armazenada com hash |
| US-02 | CA-02.1 | login correto devolve token que autentica em `/me` |
| | CA-02.2 | senha incorreta e e-mail inexistente → mesma 401 e mesma mensagem; excesso de tentativas → 429 |
| | CA-02.3 | `/me` devolve só campos não sensíveis |
| | CA-02.4 | logout → 204; mesmo token passa a 401; outro token do mesmo usuário continua válido |
| | CA-02.5 | *dataset* com todas as rotas protegidas sem token e com token inválido → 401 |
| US-03 | CA-03.1 | admin cria; descrição opcional; espaço nasce ativo |
| | CA-03.2 | nome ausente; capacidade 0, negativa, decimal, texto; abertura ≥ fechamento; horário malformado; nenhuma linha criada |
| | CA-03.3 | edita dados; desativa; reativa; espaço inexistente → 404 |
| | CA-03.4 | usuário comum em POST/PATCH → 403 |
| | CA-03.5 | desativar preserva reservas confirmadas e histórico consultável; nova reserva → 409; reativar volta a permitir; concorrência criação×desativação (R10) |
| | CA-03.6 | rejeita fechar antes do fim de reserva futura; rejeita abrir depois do início; rejeita com reserva **em andamento**; aceita quando só há reservas encerradas ou canceladas; horário anterior mantido após rejeição; capacidade/descrição não alteram reservas; concorrência criação×horário (R10) |
| US-04 | CA-04.1 | comum lista/detalha só ativos; admin vê também inativos |
| | CA-04.2 | inexistente → 404; inativo → 404 para comum e 200 para admin |
| | CA-04.3 | campos retornados; sem dados pessoais de reservas |
| US-05 | CA-05.1 | funcionamento, ocupados e livres ordenados; livres sem sobreposição; hoje exclui passado; 10:15:30 → livre a partir de 10:16:00; 10:15:00 sem arredondar; respeita funcionamento |
| | CA-05.2 | canceladas e reservas de outros espaços não ocupam |
| | CA-05.3 | dia sem reservas → funcionamento restante livre; totalmente ocupado → `free` vazio; hoje após o fechamento → `free` vazio; sem intervalos de duração zero |
| | CA-05.4 | data ausente/inválida/passada → 422; inexistente → 404 (comum e admin); inativo → 404 (comum) e 409 (admin); sem nomes de outros responsáveis |
| | CA-05.5 | a consulta não cria nem altera dados; reserva feita após a consulta → criação revalida e retorna conflito |
| US-06 | CA-06.1 | cria reserva confirmada vinculada ao autenticado |
| | CA-06.2 | `space_id` inexistente → 422; espaço inativo → 409 |
| | CA-06.3 | início passado (relógio real); fim = início; fim < início; dias locais diferentes; 07:59–09:00; 17:00–18:01; segundos ≠ 0; offset ausente; offsets diferentes de -03:00 normalizados corretamente (inclusive virada de dia em UTC); nenhuma reserva criada |
| | CA-06.4 | *dataset* dos casos de borda de conflito (abaixo) |
| | CA-06.5 | adjacência antes e depois; reserva cancelada; outro espaço; várias adjacentes |
| | CA-06.6 | testes de concorrência (R10): mesmo intervalo (2 processos: um 201 e um 409; 8 processos: um 201 e sete 409); parcialmente sobrepostos e contido (2 processos cada: **exatamente** um 201 e um 409); adjacentes e espaços distintos (todos 201) |
| | CA-06.7 | chave `user_id` presente (valor, `null`, `""`) → 422; responsável é sempre o autenticado |
| US-07 | CA-07.1 | só reservas próprias, confirmadas e canceladas, futuras e passadas; vale também para admin; paginação (`page`, `per_page`, `meta`) |
| | CA-07.2 | detalhe de reserva própria, inclusive cancelada |
| | CA-07.3 | reserva de outro (usuário comum e admin) → 403 |
| | CA-07.4 | lista vazia → 200; reserva inexistente → 404 |
| US-08 | CA-08.1 | cancela reserva própria futura, inclusive com espaço desativado; status e `cancelled_at` registrados; registro preservado |
| | CA-08.2 | após cancelar, o período aparece livre e outro usuário consegue reservar |
| | CA-08.3 | outro usuário e admin → 403, sem alteração |
| | CA-08.4 | inexistente → 404; já cancelada → 409; em andamento → 409; passada → 409; registro inalterado; cancelamento duplo concorrente (R10) |
| US-09 | CA-09.1 | lista todas (usuários, espaços inativos, canceladas) com responsável identificado e sem segredos; paginada |
| | CA-09.2 | filtros por espaço, período e status isolados e combinados por E |
| | CA-09.3 | interseção de período (datas inclusivas em calendário local; dia seguinte exclusivo); sem correspondência → vazia; datas inválidas ou invertidas; só um limite; `space_id` inexistente; status inválido → 422 |
| | CA-09.4 | usuário comum → 403; acesso admin não permite cancelar reserva alheia (coberto em CA-08.3) |

**Casos de borda do documento (espaço 08:00–18:00, reserva 10:00–11:00, dia futuro)** — um *dataset* com uma linha por solicitação: 09:00–10:00 permitida; 09:30–10:30 conflito; 10:00–11:00 conflito; 10:15–10:45 conflito; 10:30–11:30 conflito; 09:00–12:00 conflito; 11:00–12:00 permitida; 08:00–09:00 permitida; 17:00–18:00 permitida; 07:59–09:00 e 17:00–18:01 rejeitadas; 12:00–12:00 e 13:00–12:00 rejeitadas; 17:00–08:00 do dia seguinte rejeitada; 10:00–11:00 em outro espaço permitida; 10:00–11:00 após cancelar a existente permitida.

**Outros casos de borda**: espaço livre, totalmente ocupado e com várias reservas adjacentes (disponibilidade sem intervalos negativos ou de duração zero); usuário comum tentando perfil administrativo ou reservar por outra pessoa; dia atual parcialmente decorrido; cancelamento repetido, de reserva iniciada, alheia ou inexistente sem efeitos indevidos; criações simultâneas inclusive parcialmente sobrepostas; concorrência entre mudança de estado/horário do espaço e criação (R10).

**Regras RN-01 a RN-14**: cobertas pelos cenários acima e verificadas pelo teste *Meta* (rastreabilidade), sem testes adicionais.

## Decisões Técnicas Aprovadas

Decisões técnicas que interpretam a spec, **aprovadas por Laiendes Santana** (itens 1 a 8 na revisão preliminar; o item 9 é informativo e o plano como um todo na revisão final). Detalhes em [research.md](./research.md):

1. **Precisão de minuto**: rejeitar com 422 entradas com segundos ≠ 0 (em vez de truncar). [R3]
2. **`space_id` inexistente no corpo de `POST /reservations`**: 422 em `space_id` (e não 404). [R7]
3. **Reserva alheia em `GET /reservations/{id}`**: 403 (e não 404 para ocultar existência). [R7]
4. **Conflito de horário do espaço (CA-03.6)**: 409 `space_hours_conflict`. [R7]
5. **Expiração de tokens**: sem expiração (padrão do Sanctum); expiração configurável fica fora do escopo. [R4]
6. **Administrador inicial por comando Artisan** (em vez de seeder). [R5]
7. **Listagem de espaços sem paginação** (a constituição exige paginação só para reservas). [R7/contrato]
8. **Tabelas padrão removidas** do esqueleto (`jobs`, `failed_jobs`, `sessions`, `password_reset_tokens`; e-mail verificado/remember_token), por estarem fora do escopo. [R8]
9. **Endpoints do README mantidos sem alterações** (nenhum ajuste foi necessário).
10. **Limite técnico de `page`**: máximo 2147483647 (aprovado no Checkpoint 10), evitando estouro do `OFFSET` (500); acima disso, 422. [R7/contrato]
11. **Ordenação da listagem administrativa** (`GET /api/admin/reservations`): `starts_at DESC, id DESC` (aprovada no Checkpoint 12), a mesma da listagem pessoal. [R7/contrato]

## Project Structure

### Documentation (this feature)

```text
specs/001-reserva-facil-mvp/
├── spec.md              # Especificação aprovada
├── plan.md              # Este arquivo (/speckit-plan)
├── research.md          # Decisões técnicas e alternativas (Phase 0)
├── data-model.md        # Modelo de dados e restrições (Phase 1)
├── quickstart.md        # Guia de validação (Phase 1)
├── contracts/
│   └── openapi.yaml     # Contrato REST proposto (Phase 1)
├── checklists/
│   └── requirements.md  # Qualidade da especificação
└── tasks.md             # Fase 2 (/speckit-tasks — NÃO criado por este comando)
```

### Source Code (repository root)

Projeto único Laravel na raiz, criado por *scaffold* sem sobrescrever o que existe (R12). Arquivos e pastas **existentes e preservados**: `README.md`, `docs/sdd/`, `.specify/`, `.claude/`, `specs/`, `.git/`, `.gitignore` (mesclado, não substituído).

```text
app/
├── Console/Commands/CreateAdminCommand.php      # reservafacil:create-admin
├── Enums/                                       # UserRoleEnum, ReservationStatusEnum
├── Exceptions/Domain/                           # exceções de domínio → formato de erro único
├── Http/
│   ├── Controllers/Api/                         # Auth, Space, Availability, Reservation, AdminReservation
│   ├── Middleware/EnsureUserIsAdmin.php
│   ├── Requests/                                # Form Requests
│   └── Resources/                               # API Resources
├── Models/                                      # User, Space, Reservation
├── OpenApi/                                     # atributos OpenAPI (info, schemas, operações)
├── Repositories/                                # UserRepository, SpaceRepository, ReservationRepository
├── Rules/EmailNotTakenRule.php
├── Services/                                    # Auth, User, Space, Availability, Reservation
└── Support/                                     # BusinessClock, AvailabilityCalculator
bootstrap/app.php                                # roteamento API, middleware, renderização de erros
config/reservafacil.php                          # fuso de negócio e parâmetros de paginação
database/
├── factories/                                   # User, Space, Reservation
└── migrations/                                  # users, spaces, reservations, tokens, cache (+ extensão e EXCLUDE)
docker/pgsql/create-test-database.sql            # cria reserva_facil_test na inicialização
routes/api.php
tests/
├── Arch/
├── Concurrency/
├── Feature/{Auth,Spaces,Availability,Reservations,Admin}/
├── Support/                                     # script de processo filho da concorrência
├── Unit/
├── Pest.php
└── TestCase.php                                 # guarda do banco de teste
.github/workflows/ci.yml
compose.yaml  composer.json  composer.lock  phpunit.xml  pint.json  .env.example
```

**Structure Decision**: aplicação única (sem separação backend/frontend) porque não há frontend. Camadas como diretórios Laravel convencionais, com Repositories/Services/Support adicionados em `app/`. Sem interfaces de repositório e sem DTOs genéricos (constituição II). O comando `install:api` cria `routes/api.php`; o esqueleto é curado para **não** incluir `package.json`, Vite, `resources/js|css` nem a view de boas-vindas.

## Ambiente e Scaffold (resumo; detalhes em R12 e README §1–3)

1. Preparar WSL/Docker/PHP 8.5/Composer e registrar versões.
2. `composer create-project 'laravel/laravel:^13.0'` em diretório temporário **fora** do repositório.
3. *Dry-run* `rsync --ignore-existing` (excluindo `.git/`, `.env`, `vendor/`, `README.md`, `database/database.sqlite`); revisar; copiar; mesclar `.gitignore` manualmente; curar frontend/migrations.
4. `composer install`, `.env` a partir de `.env.example` (pgsql, sem segredos), `key:generate`.
5. `composer require laravel/sail --dev`; `sail:install` com **somente pgsql**; fixar `postgres:17-alpine` e o runtime 8.5; montar o init do banco de teste.
6. `install:api` (Sanctum); instalar Pest 5/plugin (remover `phpunit/phpunit` direto se aplicável); Pint; L5-Swagger 12 e publicar configuração.
7. Nenhum comando destrutivo; nenhuma sobrescrita de arquivos rastreados.

## CI (resumo; detalhes em R12)

`.github/workflows/ci.yml`: `pull_request` e `push` em `main`; `permissions: contents: read`; serviço `postgres:17-alpine` com healthcheck e banco `reserva_facil_test`; `setup-php` (8.5, `pdo_pgsql`); `composer install` do lockfile; `.env`/`key:generate`. Ordem dos passos de verificação: (1) `pint --test`; (2) **`l5-swagger:generate`** e checagem de que `storage/api-docs/api-docs.json` existe e é JSON válido; (3) `pest` completo (Feature, Unit, Arch, Contrato, Meta, Concurrency). A geração vem **antes** da suíte porque o teste de contrato depende do arquivo. Ações fixadas por versão/SHA verificados na implementação; sem segredos além de valores descartáveis do serviço.

## Rastreabilidade (histórias → componentes)

| História | Endpoints | Services | Repositories | Pontos de atenção |
|---|---|---|---|---|
| US-01 | register | UserService | UserRepository | `role`/`is_admin` ausentes (`missing`); e-mail em minúsculas e único |
| US-02 | login, me, logout | AuthService | UserRepository (inclui emitir/revogar token) | Rate limit; revogação do token corrente |
| US-03 | POST/PATCH spaces | SpaceService | SpaceRepository, ReservationRepository | Lock do espaço; CA-03.6 |
| US-04 | GET spaces | SpaceService | SpaceRepository | 404 para inativo (usuário comum) |
| US-05 | availability | AvailabilityService | SpaceRepository, ReservationRepository | Arredondamento; 404/409 |
| US-06 | POST reservations | ReservationService | ReservationRepository, SpaceRepository | Lock + EXCLUDE; fuso |
| US-07 | GET reservations(/{id}) | ReservationService | ReservationRepository | Apenas próprias; 403 alheia |
| US-08 | PATCH cancel | ReservationService | ReservationRepository | Lock da reserva, instante único do relógio do banco para condição e `cancelled_at` |
| US-09 | GET admin/reservations | ReservationService | ReservationRepository | Filtros por E; interseção de período |

## Complexity Tracking

Sem violações da constituição a justificar. Notas de design (não são violações): o padrão *guard-closure* (R2) adiciona uma pequena indireção deliberada para manter regras no Service e transações no Repository; a restrição de exclusão e a extensão são criadas por SQL bruto **apenas em migration**, papel próprio do framework.

| Violation | Why Needed | Simpler Alternative Rejected Because |
|-----------|------------|-------------------------------------|
| — | — | — |
