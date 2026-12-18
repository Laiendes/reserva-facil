# Research & Decisões Técnicas — ReservaFácil MVP

**Data**: 2026-12-17 · **Plano**: [plan.md](./plan.md) · **Spec**: [spec.md](./spec.md)

Nenhuma pendência `NEEDS CLARIFICATION` restou no Technical Context: as ambiguidades funcionais foram resolvidas nas decisões 10.1/10.2 da especificação. Este documento registra as decisões **técnicas** (formato: Decisão → Justificativa → Alternativas). As interpretações técnicas deste documento (R3, R4, R7) foram **aprovadas por Laiendes Santana**.

> **Aviso de verificação**: nenhuma versão de pacote, imagem ou ação foi instalada ou executada neste planejamento. As versões abaixo vêm do README e devem ser conferidas na primeira tarefa de implementação (registrando as versões efetivas), sem `--ignore-platform-reqs`.

---

## R1. Estratégia de concorrência (decisão central)

**Decisão**: duas camadas complementares, ambas no PostgreSQL e acessadas apenas pelos Repositories:

1. **Lock pessimista de linha do espaço** (`SELECT … FOR UPDATE` na linha de `spaces`) dentro de uma transação, seguido de **revalidação** (espaço ativo, horário de funcionamento, sobreposição) e do `INSERT`. Toda escrita que muda o estado relevante do espaço (edição de horário, ativar/desativar) adquire o **mesmo lock** antes de decidir.
2. **Restrição de exclusão** (`EXCLUDE USING gist`) em `reservations`, sobre `(space_id =, tstzrange(starts_at, ends_at, '[)') &&)` com `WHERE status = 'confirmed'`, exigindo a extensão `btree_gist`. É a garantia final do invariante RN-06/RN-09, independente do código da aplicação.

**Por que as duas**:
- Só a **restrição** garante a não sobreposição, mas **não** cobre a coerência entre reserva e *estado* do espaço (CA-03.6, RN-02, RN-05, caso de borda "mudança de estado/horário concorrente com criação"): não existe restrição declarativa entre linhas de tabelas diferentes sem gatilhos.
- Só o **lock** resolve a coerência entre espaço e reservas e serializa as operações por espaço, mas a correção dependeria de toda escrita futura lembrar de travar. A restrição torna a violação *impossível*, mesmo por bug, script manual ou outra instância da aplicação.
- Com o lock, o caminho normal produz conflito por **revalidação** (409 limpo, sem erro de banco). A restrição só dispara se o lock for contornado; nesse caso o SQLSTATE `23P01` é traduzido no Repository para o mesmo conflito (409).

**Detalhes**:
- Nível de isolamento padrão **READ COMMITTED**. Após obter o lock da linha, a consulta de revalidação enxerga o que a transação anterior confirmou. Isso é correto e dispensa SERIALIZABLE.
- Granularidade: uma linha de espaço, portanto operações em espaços distintos não se bloqueiam (spec: "em espaços distintos não há restrição cruzada").
- Um único lock por transação (a linha do espaço), logo sem ordem de aquisição e sem risco de deadlock entre reservas/edições. O cancelamento não trava o espaço: ele trava somente a **linha da reserva** (R14), sem ordem de aquisição relativa ao lock do espaço, pois a criação apenas insere linhas novas e a edição do espaço não trava linhas de reserva.
- A revalidação de "espaço ativo", "horário" e "início não passado" ocorre **sob o lock**, lendo o estado do espaço já travado.
- Intervalos `[início, fim)` na restrição coincidem exatamente com a regra de sobreposição da especificação (adjacência não conflita).
- **Desativação × criação (CA-03.5)**: as duas operações disputam o mesmo lock. Se a reserva for confirmada primeiro, a desativação a **preserva** (a reserva continua confirmada, só novas reservas ficam impedidas); se a desativação ocorrer primeiro, a criação é rejeitada com **409 `space_inactive`**. Não existe ordem em que a desativação cancele ou apague reservas.
- **Alteração de horário × criação (CA-03.6)**: se a reserva for confirmada primeiro e o novo horário a deixaria fora do funcionamento, a alteração é rejeitada (409 `space_hours_conflict`); se a alteração vier primeiro, a criação fora do novo horário é rejeitada (422, fora do funcionamento).
- **Instante de referência**: toda decisão que depende de "agora" dentro de uma operação sob lock (início não passado, reservas "não encerradas") usa o instante lido **depois** de obter o lock (via `BusinessClock`, mockável). Ver R14 para o cancelamento.

**Alternativas rejeitadas**:
- *Somente verificar e inserir* (check-then-act): condição de corrida; proibida pela constituição III.
- *Somente restrição de exclusão*: não cobre estado/horário do espaço (ver acima).
- *Advisory lock* (`pg_advisory_xact_lock(space_id)`): equivalente funcional, mas desvinculado dos dados, menos óbvio e sem benefício sobre o lock de linha, que já existe naturalmente.
- *SERIALIZABLE com retry*: exige laço de repetição e trata falhas de serialização como erro esperado; complexidade desnecessária.
- *Lock otimista/versão*: não impede inserção concorrente de novas linhas (o conflito está entre linhas novas).

**Pegadas conhecidas**: `CREATE EXTENSION btree_gist` exige privilégio no banco. Na imagem oficial `postgres` (Sail e CI) o usuário configurado é superusuário; fora disso, a extensão deve ser provisionada previamente. A migration usa `CREATE EXTENSION IF NOT EXISTS`. A restrição e a extensão são criadas via SQL bruto **na migration**, que é papel próprio do framework (constituição II), não de Service/Controller.

---

## R2. Onde ficam o lock e a transação sem violar o SRP

**Decisão**: o Repository abre a transação e aplica o lock; o Service injeta a regra de negócio como *closure guard* recebida pelo Repository.

- `ReservationRepository::createConfirmedUnderSpaceLock(attributes, guard)`: abre a transação, trava a linha do espaço, chama `guard(Space $lockedSpace)` (regras de negócio puras do Service que lançam exceções de domínio), consulta sobreposição, insere e devolve a reserva com relações carregadas.
- `SpaceRepository::updateUnderLock(spaceId, changes, guard)`: transação, trava a linha do espaço, chama `guard(Space $locked)` (por exemplo, rejeitar horário que deixe reservas fora do funcionamento, consultando `ReservationRepository` dentro da mesma transação) e aplica a mudança.

**Justificativa**: constituição II exige que Services nunca manipulem conexão nem construam queries, e que transações/locks sejam do Repository. O guard mantém **as regras no Service** (testáveis) e **o mecanismo no Repository**.

**Models como tipos de dados vs. acesso a dados**: Services e Controllers **podem** receber, tipar e retornar instâncias de Models (por exemplo `User $actor`, `Space $space`) como *objetos de dados* já carregados pelos Repositories. Services **não podem** executar consultas nem persistências por meio deles: nada de `Model::query()/where()/find()/create()`, `->save()/update()/delete()/fill()->save()`, `->refresh()`, carregamento tardio de relações (`->load()`, acesso a relação não carregada), `->tokens()/createToken()/currentAccessToken()->delete()`. Quando um dado extra for necessário, o Service pede ao Repository.

**Alternativas**: (a) Service chamando `DB::transaction` — viola II. (b) Repository contendo todas as regras — move regra de negócio para a camada errada. (c) Interfaces/abstrações de unidade de trabalho — abstração desnecessária (constituição II: componentes concretos).

---

## R3. Tempo, fuso e intervalos

**Decisão**:
- Armazenamento: `timestamptz`; `config('app.timezone')` = `UTC`. Fuso de negócio **America/Fortaleza** em `config/reservafacil.php`.
- Classe utilitária `App\Support\BusinessClock` (sem acesso a dados): `now()`, conversão para o fuso local, limites do dia local (`[00:00, 24:00)` convertidos para instantes), `ceilToMinute`, extração de hora local. Usa `Carbon` (mockável com `Carbon::setTestNow`) para testes determinísticos de "hoje".
- Entrada: ISO 8601 com **offset explícito obrigatório** (`2027-01-20T10:00:00-03:00`, também `Z`). Offsets válidos diferentes de `-03:00` são aceitos e normalizados para o fuso local ao aplicar as regras de calendário (decisão 10.2-4).
- Saída: instantes serializados em ISO 8601 com offset `-03:00`; `opening_time`/`closing_time` como `HH:MM` locais.
- Regras aplicadas pelo Service sobre horas locais: mesmo dia local (RN-11), `abertura ≤ início` e `fim ≤ fechamento` (RN-05), `início ≥ agora` (RN-03, instante real), `fim > início` (RN-04).
- Disponibilidade de "hoje": janela livre inicia em `max(abertura, ceilToMinute(agora))`. 10:15:30 → 10:16:00; 10:15:00 permanece.
- Cálculo de livres/ocupados é uma **função pura** (`AvailabilityCalculator`) alimentada pelas reservas que o Repository entrega; fácil de testar em Unit.

**Precisão de minuto (aprovado)**: a spec diz "precisão de minuto". Decisão técnica: **rejeitar com 422** entradas com segundos ≠ 0 (ex.: `10:00:30`), em vez de truncar silenciosamente. Alternativa: truncar. Rejeitar evita gravar um instante diferente do informado.

**Alternativas**: armazenar em hora local sem fuso (perde instante, ambíguo com offsets); `timestamp` sem tz (propenso a erro).

---

## R4. Autenticação e autorização

**Decisão**:
- **Sanctum** com tokens pessoais Bearer. **A emissão e a revogação de tokens são persistência acionada pela aplicação e, portanto, responsabilidade do `UserRepository`** (`issueToken(User $user, string $name): string` e `revokeCurrentToken(User $user): void`). O `AuthService` decide *quando* emitir/revogar (credencial válida; logout) e chama o Repository; não toca em `createToken`/`currentAccessToken()`. Logout revoga somente o token corrente, preservando outras sessões (CA-02.4).
- **Funcionamento interno do framework preservado**: a resolução do token pelo guard `auth:sanctum` (consulta ao `personal_access_tokens`, atualização de `last_used_at`), a hidratação do usuário autenticado e a injeção de `$request->user()` são internas do framework e **não** são reescritas nem encapsuladas. O que a **aplicação** decide e aciona (consultar usuário por e-mail, emitir, revogar, listar, persistir) passa pelos Repositories.
- **Rate limit de login**: `RateLimiter::for('login')`, 5 tentativas por minuto por combinação e-mail+IP → 429 (CA-02.2). Resposta de credenciais inválidas: 401 genérica.
- Perfil em `UserRoleEnum` (`user`, `admin`). Autorização por perfil em **Middleware** (`admin`) → 403. Autorização por proprietário no **Service** (autorização de domínio, constituição II) → 403. Sem Policies/Gates adicionais (menos abstração; duas regras simples).
- Expiração de token: não definida no escopo (sem refresh token). Mantém-se o padrão do Sanctum (sem expiração); expiração configurável fica fora do escopo (aprovado).
- Registro: `role` e `is_admin` **não podem estar presentes** no corpo (CA-01.3): regra `missing` do Laravel no Form Request, que rejeita a presença da chave **mesmo com valor `null`** ou vazio (ao contrário de `prohibited`, que aceita `null`/vazio) → 422. Em `POST /api/reservations`, o mesmo para `user_id` (CA-06.7). Perfil sempre `user`. Testes obrigatórios por *dataset*: valor preenchido, `null`, `""`, `false`/`0`. Se algum caso passar pela regra, adota-se o mecanismo equivalente de verificar a presença da chave no input (`array_key_exists` em um hook `after()` do Form Request), mantendo 422.
- Senha: `min:8` + confirmação, sem regras de complexidade (decisão 10.2-2), hash do framework (`hashed` cast).
- E-mail case-insensitive: normalizado para minúsculas na entrada, unicidade verificada via Repository e protegida por índice único (corrida de cadastros resulta na mesma resposta 422).

**Existência de recursos em rotas**: rotas usam `{id}` numérico (`whereNumber`), **sem route-model-binding implícito**, para que toda leitura passe pelo Repository (constituição II). Id não numérico → 404.

---

## R5. Provisionamento seguro do administrador inicial

**Decisão**: comando Artisan `reservafacil:create-admin {email} {--name=}`, que:
- lê a **senha** por prompt oculto interativo ou, em modo não interativo, da variável de ambiente `ADMIN_PASSWORD` (nunca de argumento de linha de comando nem do Git);
- valida com as mesmas regras de senha/e-mail;
- chama `UserService::createAdmin`, que usa `UserRepository` (sem queries no comando nem no Service);
- falha, sem alterar nada, se o e-mail já existir (não promove usuários existentes);
- não é exposto por HTTP e não existe seeder com credenciais.

**Justificativa**: README pede mecanismo local, sem credencial pública no Git. Um comando evita senha fixa em seeder e funciona em qualquer ambiente. **Alternativas**: seeder com variáveis de ambiente (mais fácil de vazar em logs de CI/Docker); rota protegida (superfície de ataque).

---

## R6. Arquitetura em camadas

**Decisão**: estrutura Laravel padrão com camadas explícitas e **classes concretas** (sem interfaces de repositório, constituição II):

`Route → Middleware → FormRequest → Controller → Service → Repository → PostgreSQL → Resource`.

- Controllers `Api\*Controller`: injeção de Service e `FormRequest`; retornam `Resource`/`response()->noContent()`.
- Services: `AuthService`, `UserService`, `SpaceService`, `AvailabilityService`, `ReservationService`.
- Repositories: `UserRepository`, `SpaceRepository`, `ReservationRepository` (únicos que importam Models/`DB`).
- Models: `User`, `Space`, `Reservation` (relações, casts de Enum e datetime; sem consultas de negócio). Trafegam entre Repositories, Services, Controllers e Resources como **objetos de dados**; Services e Controllers podem tipá-los e lê-los, mas **somente Repositories** consultam e persistem (R2).
- Enums: `UserRoleEnum`, `ReservationStatusEnum`.
- Exceções de domínio (`App\Exceptions\Domain\*`) renderizadas por um único *handler* (`bootstrap/app.php`) no formato de erro padrão.
- **Testes de arquitetura** (Pest Arch + varredura, ver R9) impõem as fronteiras, tornando a constituição verificável por CI: Models podem ser **referenciados como tipos de dados** em Services e Controllers (consistente com R2), enquanto consultas e persistências — diretas via Eloquent/`DB` — só são aceitas em `app/Repositories`. Chamadas **a Repositories** a partir de Services são o caminho legítimo e não são violações.

**Alternativa rejeitada**: Actions/UseCases, DTOs genéricos, interfaces de Repository: abstração sem necessidade no MVP.

---

## R7. Contrato de erro e status HTTP

**Decisão**: formato único para toda a API:

```json
{ "message": "texto legível", "code": "identificador_estável", "errors": { "campo": ["mensagem"] } }
```
`errors` aparece apenas em 422. Nunca contém stack trace, SQL nem dados sensíveis (também com `APP_DEBUG=true` no contrato da API). Mapeamento: 401 (`unauthenticated`/`invalid_credentials`), 403 (`forbidden`), 404 (`not_found`), 409 (`reservation_conflict`, `space_inactive`, `space_hours_conflict`, `reservation_not_cancellable`), 422 (`validation_failed`), 429 (`too_many_attempts`). Detalhes por endpoint no contrato OpenAPI.

**Decisões técnicas sobre casos que a spec deixa ao plano** (todas **aprovadas**):
- `space_id` inexistente no corpo de `POST /api/reservations` → **422** com erro em `space_id` (referência inválida no corpo, não recurso da URL).
- Espaço inativo em `POST /api/reservations` → **409** `space_inactive`.
- Reserva de outra pessoa em `GET /api/reservations/{id}` → **403** (constituição IV: "403 proprietário proibido"). Inexistente → 404.
- Cancelamento de reserva alheia → **403**; já cancelada/iniciada/passada → **409** `reservation_not_cancellable`.
- Horário que deixaria reserva fora do funcionamento (CA-03.6) → **409** `space_hours_conflict`.
- Listagem administrativa de reservas (`GET /api/admin/reservations`): ordenação **`starts_at DESC, id DESC`** (aprovada no Checkpoint 12), a mesma da listagem pessoal.
- Paginação (`page`): **máximo 2147483647** (aprovado no Checkpoint 10), proteção técnica contra valores excessivos que estourariam o `OFFSET` do PostgreSQL (500); acima disso → **422** no campo `page`. Não altera requisito funcional.

---

## R8. Modelo de dados e integridade

Ver [data-model.md](./data-model.md). Pontos de decisão: chaves `bigint`; FKs `RESTRICT` (sem exclusão física); `CHECK` para papel, status, capacidade, `abertura < fechamento`, `fim > início` e coerência `status`/`cancelled_at`; e-mail normalizado com índice único; restrição de exclusão para reservas confirmadas; índices para listagens pessoais e administrativas.

**Migrations/scaffold**: removidas as tabelas padrão não usadas pelo escopo (`jobs`, `failed_jobs`, `sessions`, `password_reset_tokens`); mantidas `cache`/`cache_locks` (o limitador de login usa o cache). `QUEUE_CONNECTION=sync`, `SESSION_DRIVER=array`, `CACHE_STORE=database`; **sem Redis**.

---

## R9. Estratégia de testes

**Decisão**: Pest 5 com o plugin Laravel; descrições em português. A matriz completa **CA → cenários de teste**, incluindo todas as linhas dos casos de borda, está em [plan.md](./plan.md) ("Matriz de cobertura de testes"). Não há testes para itens fora do escopo.

- **Feature** por história (`tests/Feature/{Auth,Spaces,Availability,Reservations,Admin}`), no mínimo um teste por critério CA, nomeado com o ID (ex.: `it('CA-06.4: rejeita sobreposição parcial com reserva confirmada')`); variações por *datasets*.
- **Unit**: `AvailabilityCalculator`, `BusinessClock` e a decisão de elegibilidade de cancelamento (com repositório substituído por *double*), cobrindo fronteiras de tempo de forma determinística com `Carbon::setTestNow`.
- **Arch** (impõe a constituição II e é consistente com R2):
  - Pest Arch (`expect(...)->not->toUse(...)`): Controllers, Resources, Requests e Services **não usam** `Illuminate\Support\Facades\DB`, `Illuminate\Database\Query\*`, `Illuminate\Database\Eloquent\Builder` nem `Laravel\Sanctum\*` para operações de dados. Referenciar `App\Models\*` **como tipo** (parâmetro, retorno, propriedade) é **permitido** nessas camadas.
  - Varredura de código-fonte em `app/Services`, `app/Http/Controllers`, `app/Http/Resources`, `app/Http/Requests` que falha somente em **operações diretas do Eloquent ou do framework sobre Models**: chamadas estáticas em classes de Model (`User::`, `Space::`, `Reservation::` e qualquer `App\Models\*::`), e chamadas de persistência/relação/token (`->save(`, `->update(`, `->delete(`, `->fill(`, `->load(`, `->refresh(`, `->tokens(`, `->createToken(`, `->currentAccessToken(`, `->newQuery(`) quando o **receptor não for um Repository injetado**.
  - **Chamadas legítimas a Repositories não são violações**: a varredura ignora chamadas cujo receptor termina em `Repository` (por convenção de nomes das propriedades injetadas, p.ex. `$this->reservationRepository->update(...)`, `->cancelIfEligible(...)`, `->issueToken(...)`), para não confundir o nome de um método do Repository com uma operação do Eloquent.
  - Somente `app/Repositories` usa `DB`/Eloquent como acesso a dados; Enums terminam em `Enum`; sem funções de debug.
- **Concorrência** (R10) em PostgreSQL real.
- **Contrato**: lê `storage/api-docs/api-docs.json` e confere que toda rota `api/*` possui operação documentada, com exemplos/respostas. O arquivo é **gerado antes** da suíte (R12); se ausente, o teste **falha** com mensagem explicando a geração (não é ignorado).
- **Meta de rastreabilidade**: teste que lê os IDs CA/RN de `docs/sdd/SPECIFICATION.md` e verifica que **cada CA** aparece em ao menos um teste, e que **nenhum** ID citado nos testes inexiste na especificação (evita testes fora do escopo).
- Tempo: `Carbon::setTestNow` para "hoje", arredondamento e "em andamento" (relógio da aplicação). Reservas em estados passado/em andamento/futuro são criadas por *factories* com margens grandes (≥ 30 min) em relação ao relógio real do banco, nunca no limite exato (ver R14).
- Banco de teste: `reserva_facil_test` em PostgreSQL 17 com **guarda** no `TestCase` que **falha** a suíte se `current_database()` não for **exatamente** `reserva_facil_test` (o sufixo `_test` não basta) **antes** de qualquer migração, truncation ou operação destrutiva. `RefreshDatabase` nas suítes comuns; truncation com dados *commitados* nas de concorrência.
- Nunca SQLite (constituição V). `migrate:fresh`/truncation somente no banco de teste, nunca no de demonstração.

---

## R10. Teste de concorrência real

**Decisão**: grupo Pest `concurrency`, com **processos PHP independentes** (`Symfony\Component\Process`, já presente no framework), cada um com **sua própria conexão PostgreSQL**, exercitando a **pilha HTTP completa** (Rota → Middleware → Form Request → Controller → Service → Repository → PostgreSQL → Resource) para verificar os códigos reais **201 e 409**.

**Isolamento obrigatório (antes de tudo)**:
- O `TestCase` e o script filho **abortam** (falha, não skip) se `APP_ENV` ≠ `testing` ou se `SELECT current_database()` ≠ `reserva_facil_test`.
- O pai monta explicitamente o ambiente dos filhos (`APP_ENV=testing`, `DB_DATABASE=reserva_facil_test`, host/credenciais de teste) em vez de herdar o ambiente do shell, e o filho reconfirma o banco após conectar.
- Truncation apenas depois da guarda.

**Protocolo (processos prontos antes da largada)**:
1. **Preparação com dados commitados**: o pai (sem transação envolvente) trunca e cria usuários, tokens Sanctum e espaços com *factories*/Repository; os dados ficam visíveis a outras conexões. O pai confirma por consulta própria que existem.
2. **Dimensionar**: o pai inicia N filhos (`tests/Support/concurrent_request.php`), cada um recebendo por stdin um JSON (token, método, URL, corpo).
3. **Preparo**: cada filho inicializa a aplicação, constrói a `Request`, abre a conexão, executa uma consulta trivial e a guarda `current_database()`, e só então escreve `READY` no stdout.
4. **Barreira**: o pai espera `READY` de **todos** os filhos (com *timeout*; falha se algum não ficar pronto). Então envia a cada um, por stdin, o mesmo instante absoluto de largada (`go_at ≈ agora + 300 ms`, relógio monotônico/`microtime`). Cada filho aguarda ativamente até `go_at` e então despacha a requisição ao *kernel* HTTP.
5. **Resultado**: cada filho imprime `{status, code, body}`. O pai espera o término de todos (com *timeout*) e valida.

**Cenários e asserções**:

| Cenário | Asserção |
|---|---|
| 2 processos, mesmo espaço e **mesmo** intervalo (usuários diferentes) | Status = {201, 409}; 409 com `code=reservation_conflict`; **uma** linha `confirmed` no intervalo (consulta direta) |
| 8 processos, mesmo espaço e mesmo intervalo | Exatamente um 201 e sete 409; uma linha confirmada |
| 2 processos, intervalos **parcialmente sobrepostos** (10:00–11:00 vs 10:30–11:30), sem conflito prévio | **Exatamente um 201 e um 409** (`reservation_conflict`); uma única reserva confirmada; nenhuma sobreposição no banco (consulta de verificação) |
| 2 processos, um intervalo **contido** no outro (10:00–11:00 vs 10:15–10:45), sem conflito prévio | **Exatamente um 201 e um 409**; uma única reserva confirmada |
| **Adjacentes** (10–11 e 11–12) simultâneos | Ambos 201 |
| **Espaços distintos**, mesmo intervalo | Ambos 201 |
| Criação × **desativação** do mesmo espaço (CA-03.5) | Estado final: espaço inativo. Resultado A: criação 201 **e** desativação 200, com a reserva **preservada e confirmada**; resultado B: desativação 200 primeiro e criação **409 `space_inactive`** sem linha de reserva. Nunca uma reserva criada após a desativação nem reserva cancelada/apagada pela desativação |
| Criação × **alteração de horário** (CA-03.6), ex.: reserva 17:00–18:00 vs fechamento→16:00 | Resultado A: criação 201 e alteração 409 `space_hours_conflict` (horário original mantido); resultado B: alteração 200 e criação 422 (fora do funcionamento). Nunca ambas com sucesso |
| **Cancelamento duplo** simultâneo da mesma reserva (CA-08.4) | Um 200 e um 409 `reservation_not_cancellable`; reserva `cancelled` com um único `cancelled_at` |

Em todos os cenários, os filhos executam o código real; o pai assevera os **códigos HTTP** recebidos e o **estado final do banco** por consulta independente.

**Teste da restrição de exclusão (*backstop*, não é via aplicação)**: usa **duas conexões PostgreSQL independentes** (duas conexões nomeadas no teste, `pgsql` e uma segunda, com `purge` entre usos), dados commitados:
1. Conexão A insere e **commita** uma reserva confirmada 10:00–11:00; a conexão B insere sobreposta → erro SQLSTATE `23P01`; adjacente (11:00–12:00) → aceita; sobreposta com status `cancelled` → aceita.
2. Com A mantendo a transação **aberta** (inserção ainda não commitada), a conexão B tenta inserir sobreposta com `lock_timeout` curto → `55P03` (prova que a restrição espera a transação concorrente); A faz rollback e B reexecuta com sucesso.
Os inserts diretos são *fixtures de teste*, papel permitido pela constituição II; a restrição não depende do lock da aplicação.

**Justificativa**: constituição V proíbe simular concorrência com chamadas sequenciais. **Alternativas rejeitadas**: `pcntl_fork` (compartilha estado/conexões, extensão extra); várias conexões em um único processo (não é paralelo real); requisições simultâneas via Swagger (não é teste automatizado).

Observação: filhos rodam no mesmo container Sail/runner CI; o banco de teste precisa estar acessível por todos com o mesmo `DB_HOST`.

---

## R11. OpenAPI / Swagger UI

**Decisão**: **L5-Swagger 12.x** (swagger-php por atributos PHP) com os atributos concentrados em classes dedicadas `app/OpenApi/*` (info, segurança Bearer, schemas, operações), mantendo os Controllers finos. Esquema de segurança `bearerAuth`; exemplos fictícios; respostas de erro reutilizáveis.

- Geração: `sail artisan l5-swagger:generate` → `storage/api-docs/api-docs.json`; UI em `/api/documentation`.
- Exposição: UI habilitada por padrão apenas em `local`/`testing`, controlada por variável de ambiente (nome exato definido na implementação conforme a configuração publicada do pacote); desligada em produção (constituição V).
- O contrato revisável deste plano é [contracts/openapi.yaml](./contracts/openapi.yaml); a implementação deve gerar documentação equivalente e o teste de contrato de rotas garante a cobertura.

---

## R12. Ambiente, scaffold e CI

**Ambiente** (Sail): PHP 8.5 (runtime `8.5`) + `postgres:17-alpine` fixado (sem `latest`), Compose gerado por `sail:install --with=pgsql`, sem Redis/Mailpit/etc. Script de init em `docker/pgsql/create-test-database.sql` (montado em `docker-entrypoint-initdb.d`) cria `reserva_facil_test`; para volume já inicializado, usar o comando manual do README (§4).

**Scaffold sem sobrescrever** (README §3): `composer create-project` em diretório temporário **fora** do repositório → *dry-run* com `rsync --ignore-existing` excluindo `.git/`, `.env`, `vendor/`, `README.md`, `database/database.sqlite` → revisar → copiar → mesclar manualmente `.gitignore` (acrescentar entradas Laravel ausentes, mantendo as atuais) → **curar** o esqueleto: não trazer `package.json`, `vite.config.js`, `resources/js|css`, view `welcome` (sem frontend); ajustar `.env.example` (pgsql, sem segredos). `.env` nunca versionado.

**CI** (GitHub Actions, `.github/workflows/ci.yml`): gatilhos `pull_request` e `push` em `main`; `permissions: contents: read`; serviço `postgres:17-alpine` com *healthcheck*; `shivammathur/setup-php` (PHP 8.5, `pdo_pgsql`, `pgsql`, `mbstring`, `intl`…); `composer install` pelo lockfile; `.env` a partir de `.env.example`; `key:generate`; `pint --test`; **`l5-swagger:generate` (antes da suíte, pois o teste de contrato lê `storage/api-docs/api-docs.json`)**; `pest` (inclui concorrência, arch, contrato e meta de rastreabilidade); verificação de que `api-docs.json` foi gerado e é JSON válido. Ações fixadas por versão/SHA **revisadas na implementação** (não inventar SHAs aqui). Banco de teste dedicado; sem segredos além de valores descartáveis do serviço de CI.

---

## R13. Itens para validação na implementação (riscos conhecidos)

| Item | Risco | Mitigação |
|---|---|---|
| Disponibilidade de PHP 8.5 em `setup-php` e Sail runtime 8.5 | Versão recente | Confirmar na tarefa de ambiente; parar e reportar se indisponível |
| Pest 5 / plugin 5 exigem Laravel ≥ 13.23 | Resolução de dependências | Conferir `composer show`; nunca desabilitar checagem de plataforma |
| `btree_gist` | Privilégio de superusuário | Migration com `IF NOT EXISTS`; documentar |
| `install:api` interativo | Pode perguntar sobre migrations/pacote | Revisar saída; aceitar apenas Sanctum |
| Regra `missing` com valor `null`/vazio | Comportamento por versão do Laravel | Testes por *dataset* obrigatórios; fallback `array_key_exists` em `after()` (R4) |
| Chave de configuração L5-Swagger para ligar/desligar UI | Nome varia por versão | Ler a configuração publicada antes de definir |

---

## R14. Instante de referência do cancelamento (`now()` × `clock_timestamp()`)

**Problema**: CA-08.1/RN-14 exigem que o cancelamento ocorra **antes do início real** da reserva, inclusive sob corrida (cancelamentos concorrentes, espera por lock), e que `cancelled_at` registre o mesmo momento em que a condição foi avaliada.

**Fatos do PostgreSQL**: `now()`/`CURRENT_TIMESTAMP` retornam o **início da transação** e permanecem constantes durante ela; `statement_timestamp()` retorna o início da instrução; `clock_timestamp()` retorna o **relógio real no momento da avaliação** (e, chamado duas vezes, devolve valores diferentes). Um `UPDATE` que espere um lock de linha reavalia o `WHERE` depois da espera; por isso o instante de referência precisa ser lido **depois** de o lock ser obtido.

**Decisão** (tudo no Repository; o Service não executa query, transação nem lock):

`ReservationRepository::cancelIfEligible(int $reservationId)`:
1. Abre a transação.
2. **Trava a linha da reserva** (`SELECT … FROM reservations WHERE id = ? FOR UPDATE`). Se outra transação (por exemplo, outro cancelamento) a segura, espera; ao obter o lock vê o estado confirmado mais recente.
3. **Somente depois do lock**, lê o relógio real do banco **uma única vez**: `SELECT clock_timestamp()` → instante de referência `ref`.
4. Executa o `UPDATE reservations SET status = 'cancelled', cancelled_at = :ref, updated_at = :ref WHERE id = ? AND status = 'confirmed' AND starts_at > :ref`, onde `:ref` é **o mesmo valor** em todos os pontos (condição temporal e `cancelled_at`).
5. Confirma a transação. Zero linhas afetadas → devolve vazio (não elegível); o Service traduz em 409 `reservation_not_cancellable`.

Como a linha já está travada, o `UPDATE` não espera nem reavalia; a operação é **atômica** (lock + leitura do relógio + condição + escrita na mesma transação). `now()`/`CURRENT_TIMESTAMP` **não** são usados.

**Camadas e papéis**:
- **Service** (`ReservationService::cancel`): carrega a reserva (404), verifica proprietário (403) e faz uma **pré-checagem** de elegibilidade com `BusinessClock::now()` (mockável) para classificar o motivo da rejeição (já cancelada / em andamento / passada → 409). Essa pré-checagem é a parte **determinística nos testes** (`Carbon::setTestNow`), inclusive a fronteira exata `agora == starts_at` (já iniciada → rejeitada; `starts_at > agora` exigido). Ela **não** é a garantia definitiva; a garantia é a do Repository.
- **Repository**: garantia definitiva, com o relógio real do banco.
- Lock da linha da reserva não conflita com o lock do espaço da criação/edição (a criação só insere linhas novas e a edição do espaço não trava linhas de reserva), então não há risco de deadlock.

**Testes determinísticos**:
- Service (com *double* do Repository) e *Feature* com `setTestNow`: fronteiras, em andamento, passada, futura.
- Banco: a camada do Repository é testada com reservas criadas por *factory* com margens grandes (futura: dias à frente; em andamento: início 30 min atrás e fim 30 min à frente; passada: dias atrás) em relação ao relógio **real** do banco; verifica-se que `cancelled_at` é posterior ao instante da requisição e anterior ao fim do teste, e que reservas já iniciadas **não** mudam. **Não** se testa a fronteira de milissegundos no banco (inerentemente não determinística). O teste de cancelamento duplo concorrente (R10) cobre a corrida (um 200 e um 409, um único `cancelled_at`).
- Varredura de código: o `ReservationRepository` não usa `now()`/`CURRENT_TIMESTAMP`/`NOW()` no cancelamento, e o método de cancelamento contém uma única leitura de `clock_timestamp()` posterior ao `FOR UPDATE`.

**Alternativas**: `UPDATE` único com `clock_timestamp()` em dois pontos (condição e `cancelled_at` poderiam divergir e a avaliação poderia ocorrer antes da espera de lock); passar o `now` da aplicação como parâmetro (determinístico, mas sujeito a defasagem entre leitura e execução e à diferença de relógio aplicação×banco); usar somente `now()` (incorreto sob transações/esperas). A escolha combina previsibilidade nos testes (pré-checagem) com garantia de "início real" no banco.
