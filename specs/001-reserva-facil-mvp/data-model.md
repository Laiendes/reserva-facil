# Modelo de Dados — ReservaFácil MVP

**Plano**: [plan.md](./plan.md) · **Spec**: [spec.md](./spec.md) · **Decisões**: [research.md](./research.md)

Banco: PostgreSQL 17. Descrição lógica, **sem código de migration** (as migrations serão geradas nas tarefas). Instantes em `timestamptz` (UTC); horários de funcionamento em `time` local de America/Fortaleza.

## Enums (PHP, sufixo `Enum`)

| Enum | Casos | Persistência |
|---|---|---|
| `UserRoleEnum` | `user`, `admin` | `varchar(20)` + `CHECK` |
| `ReservationStatusEnum` | `confirmed`, `cancelled` | `varchar(20)` + `CHECK` |

O status do espaço é booleano (`is_active`, conforme os nomes sugeridos no README), portanto não há Enum.

## Tabela `users`

| Coluna | Tipo | Restrições |
|---|---|---|
| `id` | bigint, PK | identidade |
| `name` | varchar(255) | NOT NULL |
| `email` | varchar(255) | NOT NULL, **UNIQUE**, `CHECK (email = lower(email))` |
| `password` | varchar(255) | NOT NULL (hash do framework; nunca exposta) |
| `role` | varchar(20) | NOT NULL, DEFAULT `'user'`, `CHECK (role IN ('user','admin'))` |
| `created_at`, `updated_at` | timestamptz | — |

Removidos do esqueleto padrão: `email_verified_at`, `remember_token` (verificação de e-mail e "lembrar-me" fora do escopo). Cobre: CA-01.x, RN-12, RN-13.

## Tabela `spaces`

| Coluna | Tipo | Restrições |
|---|---|---|
| `id` | bigint, PK | — |
| `name` | varchar(255) | NOT NULL |
| `description` | text | NULL (opcional) |
| `capacity` | integer | NOT NULL, `CHECK (capacity > 0)` |
| `opening_time` | time(0) | NOT NULL (local) |
| `closing_time` | time(0) | NOT NULL, `CHECK (opening_time < closing_time)` |
| `is_active` | boolean | NOT NULL, DEFAULT `true` |
| `created_at`, `updated_at` | timestamptz | — |

Sem exclusão física (fora do escopo). Nome não é único (a spec não exige). Os horários valem todos os dias. Cobre: CA-03.x, CA-04.x.

## Tabela `reservations`

| Coluna | Tipo | Restrições |
|---|---|---|
| `id` | bigint, PK | — |
| `space_id` | bigint | NOT NULL, FK → `spaces(id)` **ON DELETE RESTRICT** |
| `user_id` | bigint | NOT NULL, FK → `users(id)` **ON DELETE RESTRICT** |
| `starts_at` | timestamptz | NOT NULL |
| `ends_at` | timestamptz | NOT NULL, `CHECK (ends_at > starts_at)` |
| `status` | varchar(20) | NOT NULL, DEFAULT `'confirmed'`, `CHECK (status IN ('confirmed','cancelled'))` |
| `cancelled_at` | timestamptz | NULL, `CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL))` |
| `created_at`, `updated_at` | timestamptz | `created_at` é o "registro de criação" |

### Restrição de integridade principal (RN-06, RN-09)

```
EXCLUDE USING gist (
  space_id WITH =,
  tstzrange(starts_at, ends_at, '[)') WITH &&
) WHERE (status = 'confirmed')
```
Requer `CREATE EXTENSION IF NOT EXISTS btree_gist`. Intervalo semiaberto `[início, fim)`: reservas adjacentes não conflitam; canceladas ficam fora da restrição (RN-07); espaços distintos não interferem.

### Índices

| Índice | Finalidade |
|---|---|
| GiST de exclusão acima (parcial `confirmed`) | Também acelera a consulta de sobreposição e disponibilidade |
| `(user_id, starts_at DESC, id DESC)` | Listagem pessoal paginada (US-07) |
| `(space_id, starts_at)` | Filtros administrativos por espaço e período (US-09) |
| `(status, starts_at)` | Filtro administrativo por status |

### Regras **não** expressas no banco (garantidas pelo Service sob o lock do espaço)

- Início não passado (depende do relógio), mesmo dia local, dentro do funcionamento e precisão de minuto (dependem do fuso/horário do espaço).
- Espaço ativo no momento da criação.

## Relacionamentos

```
users 1 ──── * reservations * ──── 1 spaces
```
- `User hasMany Reservation`; `Space hasMany Reservation`; `Reservation belongsTo User`, `belongsTo Space`.
- Relações carregadas **no Repository** (eager loading) para os Resources; nenhum Resource dispara consulta.

## Tabela `personal_access_tokens` (Sanctum)

Criada pela migration do pacote; armazena o hash do token (nunca o token em claro). A emissão e a revogação **acionadas pela aplicação** são feitas pelo `UserRepository`; logout remove apenas a linha do token corrente. A leitura do token pelo guard `auth:sanctum` é funcionamento interno do framework.

## Transições de estado da reserva

```
confirmed ──(cancelamento pelo responsável, antes de starts_at)──▶ cancelled   (final)
```
- Sem estado "concluído" persistido: futura/em andamento/passada deriva de `starts_at`/`ends_at` vs. o instante atual.
- Cancelamento (no `ReservationRepository`, em uma transação): `SELECT … FOR UPDATE` da linha da reserva → leitura única de `clock_timestamp()` (`ref`) **após** o lock → `UPDATE … SET status='cancelled', cancelled_at = :ref WHERE id = ? AND status = 'confirmed' AND starts_at > :ref`, com o **mesmo** `ref` na condição e em `cancelled_at`; zero linhas afetadas → 409. Não usa `now()` (início da transação); ver R14 em [research.md](./research.md).

## Consultas relevantes (responsabilidade dos Repositories)

| Consulta | Repository | Critérios |
|---|---|---|
| Travar linha do espaço (`FOR UPDATE`) | `SpaceRepository` / `ReservationRepository` (na transação) | CA-06.6, CA-03.5, CA-03.6 |
| Travar linha da reserva (`FOR UPDATE`) para cancelar | `ReservationRepository` (na transação) | CA-08.4 |
| Existe sobreposição confirmada `starts_at < :fim AND ends_at > :inicio` no espaço | `ReservationRepository` | CA-06.4, CA-06.5 |
| Reservas confirmadas do espaço que intersectam a janela do dia | `ReservationRepository` | CA-05.x |
| Existem reservas confirmadas **não encerradas** (`ends_at > agora`) fora do novo horário (`(starts_at AT TIME ZONE 'America/Fortaleza')::time < :abertura OR (ends_at AT TIME ZONE …)::time > :fechamento`) | `ReservationRepository` | CA-03.6 |
| Reservas do usuário (paginadas, `starts_at DESC`) | `ReservationRepository` | CA-07.1 |
| Reservas administrativas com filtros (espaço, período por interseção, status), com `user` e `space` carregados | `ReservationRepository` | CA-09.x |
| E-mail existe / criar usuário (mapeia violação de unicidade) | `UserRepository` | CA-01.2 |
| Verificar credencial: buscar usuário por e-mail | `UserRepository` | CA-02.1, CA-02.2 |
| **Emitir** token Sanctum (`issueToken`) e **revogar** o token corrente (`revokeCurrentToken`) | `UserRepository` | CA-02.1, CA-02.4 |
| Cancelamento atômico: lock da reserva → `clock_timestamp()` único → `UPDATE` condicional (mesmo instante em condição e `cancelled_at`) | `ReservationRepository` | CA-08.1, CA-08.4 |
