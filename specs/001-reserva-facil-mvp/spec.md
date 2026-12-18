# Feature Specification: ReservaFácil — MVP de gestão de espaços e reservas

**Feature Branch**: `feature/reserva-facil-mvp` (o diretório da feature é independente do nome da branch)

**Created**: 2026-12-17

**Status**: Approved

**Input**: User description: "Gerar a especificação funcional oficial do MVP ReservaFácil a partir de `docs/sdd/SPECIFICATION.md` (v1.0, com decisões aprovadas das seções 10.1 e 10.2) e da constituição aprovada, preservando US-01 a US-09, os 42 critérios CA, as regras RN-01 a RN-14, a matriz de permissões, os casos de borda, as regras de concorrência, as decisões aprovadas e o que está fora do escopo."

**Rastreabilidade**: os identificadores US, CA e RN do documento de origem são mantidos sem alteração. Os requisitos funcionais (FR) abaixo referenciam os CA/RN que cobrem. Em caso de divergência, prevalece `docs/sdd/SPECIFICATION.md`.

## Contexto e objetivo

Empresas que compartilham salas de reunião e outros espaços precisam evitar conflitos, consultar horários livres e manter histórico de seus agendamentos. O ReservaFácil oferece uma forma centralizada de administrar espaços e reservas. O resultado essencial é a **impossibilidade de duas reservas confirmadas se sobreporem no mesmo espaço, mesmo sob solicitações simultâneas**.

O MVP atende uma única organização e um único fuso de negócio (America/Fortaleza). É uma API; a demonstração é feita por interface de documentação interativa da API. Não há interface de negócio própria.

## Atores e permissões

| Ação | Visitante | Usuário comum | Administrador |
|---|---|---|---|
| Cadastrar conta comum / autenticar | Sim | — | — |
| Identificar a própria conta / sair | Não | Sim | Sim |
| Listar espaços e consultar detalhes | Não | Sim (ativos) | Sim (todos) |
| Consultar disponibilidade | Não | Sim (ativos) | Sim (ativos; espaço inativo resulta em conflito, ver decisão 10.2-7) |
| Cadastrar, editar, ativar ou desativar espaços | Não | Não | Sim |
| Criar reserva | Não | Sim | Sim |
| Listar e consultar próprias reservas | Não | Sim | Sim |
| Cancelar própria reserva elegível | Não | Sim | Sim |
| Listar todas as reservas e aplicar filtros administrativos | Não | Não | Sim |
| Cancelar reserva de outra pessoa | Não | Não | Não |

Um administrador possui também as permissões de usuário comum. O cadastro público não permite promoção de perfil. O administrador inicial é provisionado de forma controlada, conforme definido no plano técnico.

## User Scenarios & Testing *(mandatory)*

### US-01 — Cadastrar conta comum (Priority: P1)

Como visitante, quero criar minha conta para poder reservar espaços.

**Why this priority**: sem conta não há identidade, e sem identidade não há reserva (RN-01).

**Independent Test**: enviar um cadastro válido e verificar a criação de uma conta comum; enviar cadastros inválidos e verificar que nenhuma conta é criada.

**Acceptance Scenarios** (critérios de origem):

1. **CA-01.1** — **Given** nome, e-mail válido ainda não cadastrado e senha válida, **When** o visitante solicita o cadastro, **Then** o sistema cria uma conta comum.
2. **CA-01.2** — **Given** dados ausentes, e-mail inválido ou duplicado (inclusive variação de maiúsculas) ou senha inválida, **When** o cadastro é solicitado, **Then** é rejeitado sem criar conta.
3. **CA-01.3** — **Given** uma solicitação que tenta definir perfil administrativo, **When** o cadastro é solicitado, **Then** esse campo é rejeitado e jamais se cria administrador por essa via.
4. **CA-01.4** — **Given** qualquer cadastro, **Then** a credencial é protegida e nenhuma resposta revela senha ou sua forma protegida.

---

### US-02 — Acessar e encerrar minha sessão (Priority: P1)

Como usuário, quero autenticar-me, identificar minha conta e sair, para proteger meus dados.

**Why this priority**: toda operação de negócio depende de autenticação.

**Independent Test**: autenticar com credenciais corretas e incorretas, consultar a própria identificação, sair e verificar que a credencial usada deixa de valer.

**Acceptance Scenarios**:

1. **CA-02.1** — **Given** credenciais corretas, **When** o usuário se autentica, **Then** recebe uma credencial de acesso válida para operações autorizadas.
2. **CA-02.2** — **Given** credenciais incorretas, **When** o usuário tenta autenticar-se, **Then** a rejeição é genérica, sem indicar se a conta existe; tentativas excessivas são limitadas.
3. **CA-02.3** — **Given** uma credencial válida, **When** o usuário consulta sua identificação, **Then** vê somente seus dados, sem campos sensíveis.
4. **CA-02.4** — **Given** que o usuário saiu, **Then** a credencial usada na sessão deixa de ser aceita; outras sessões do mesmo usuário não são revogadas por esse logout.
5. **CA-02.5** — **Given** ausência de credencial válida, **When** qualquer operação protegida é solicitada, **Then** ela é negada (aplica-se a todos os módulos).

---

### US-03 — Gerenciar espaços (Priority: P1)

Como administrador, quero cadastrar, editar e controlar o status dos espaços, para organizar a infraestrutura disponível.

**Why this priority**: sem espaços cadastrados não há o que reservar.

**Independent Test**: como administrador, cadastrar, editar, desativar e reativar um espaço; como usuário comum, tentar as mesmas operações e verificar a negação.

**Acceptance Scenarios**:

1. **CA-03.1** — **Given** um administrador e dados válidos (nome, descrição opcional, capacidade inteira positiva, abertura anterior ao encerramento), **When** cadastra um espaço, **Then** o espaço é criado e inicia ativo.
2. **CA-03.2** — **Given** dados ausentes ou inválidos, **When** o cadastro é solicitado, **Then** é rejeitado, sem persistência parcial.
3. **CA-03.3** — **Given** um espaço existente, **When** o administrador edita dados válidos ou o ativa/desativa, **Then** a alteração é aplicada; espaço inexistente é sinalizado.
4. **CA-03.4** — **Given** um usuário comum, **When** tenta qualquer operação de gestão, **Then** não consegue realizá-la.
5. **CA-03.5** — **Given** a desativação de um espaço, **Then** reservas já registradas não são canceladas nem apagadas, novas reservas ficam impedidas até a reativação e o histórico permanece consultável.
6. **CA-03.6** — **Given** uma alteração de horário de funcionamento que deixaria uma reserva confirmada futura ou em andamento fora do funcionamento, **When** solicitada, **Then** é rejeitada e o horário anterior permanece. Alterar capacidade e descrição não altera reservas anteriores.

---

### US-04 — Consultar espaços (Priority: P2)

Como usuário, quero encontrar espaços para decidir qual reservar.

**Why this priority**: permite descobrir o que reservar; a reserva em si depende de conhecer o identificador do espaço.

**Independent Test**: com espaços ativos e inativos, listar e consultar detalhes como usuário comum e como administrador.

**Acceptance Scenarios**:

1. **CA-04.1** — **Given** espaços ativos e inativos, **When** um usuário comum lista e consulta detalhes, **Then** vê somente os ativos; o administrador vê também os inativos.
2. **CA-04.2** — **Given** um espaço inexistente ou inativo (para usuário comum), **When** consultado individualmente, **Then** nenhum detalhe é retornado e a consulta é sinalizada como recurso inexistente (decisão 10.2-7).
3. **CA-04.3** — **Given** qualquer consulta, **Then** a resposta inclui nome, descrição, capacidade, horário de funcionamento e estado, sem dados pessoais de reservas.

---

### US-05 — Consultar disponibilidade (Priority: P2)

Como usuário, quero visualizar os horários ocupados e livres de um espaço para escolher um período válido.

**Why this priority**: orienta a escolha do período, mas não substitui a validação na criação.

**Independent Test**: para um espaço com reservas conhecidas, consultar uma data futura e a data de hoje e comparar os intervalos ocupados e livres.

**Acceptance Scenarios**:

1. **CA-05.1** — **Given** um espaço ativo e uma data de hoje ou futura, **When** a disponibilidade é consultada, **Then** o usuário recebe o horário de funcionamento e os intervalos ocupados e livres, ordenados cronologicamente, com intervalos livres sem sobreposição. Quando a data é hoje, o tempo passado é excluído e o primeiro horário livre é o instante atual arredondado para cima até o próximo minuto inteiro, respeitando as demais reservas e o funcionamento: às 10:15:30 o primeiro horário livre possível é 10:16:00; às 10:15:00 exatos não há arredondamento.
2. **CA-05.2** — **Given** reservas confirmadas, canceladas e de outros espaços, **Then** apenas as confirmadas do espaço consultado ocupam intervalos.
3. **CA-05.3** — **Given** um dia sem reservas, **Then** o período de funcionamento ainda não passado é livre; quando não há período livre, a lista de livres é vazia.
4. **CA-05.4** — **Given** data ausente, inválida ou passada, **Then** a consulta é rejeitada. **Given** espaço inexistente (qualquer perfil), **Then** a resposta é de recurso inexistente (404). **Given** espaço inativo consultado por usuário comum, **Then** recurso inexistente (404); consultado por administrador, **Then** conflito de estado (409). Nomes de outros responsáveis nunca são revelados.
5. **CA-05.5** — **Given** qualquer resposta de disponibilidade, **Then** ela é uma fotografia do momento, não uma garantia de reserva; a criação sempre revalida a disponibilidade.

---

### US-06 — Criar reserva (Priority: P1)

Como usuário autenticado, quero reservar um espaço por um intervalo válido.

**Why this priority**: é o resultado central do produto, e a garantia de não sobreposição é o seu requisito mais crítico.

**Independent Test**: criar reservas válidas, adjacentes e conflitantes sobre o mesmo espaço, e disparar duas solicitações conflitantes simultâneas verificando que só uma é confirmada.

**Acceptance Scenarios**:

1. **CA-06.1** — **Given** espaço ativo, período ainda não passado, dentro do funcionamento, início anterior ao fim e sem conflito, **When** o usuário solicita a reserva, **Then** é criada uma reserva confirmada vinculada à sua identidade.
2. **CA-06.2** — **Given** um identificador de espaço inexistente, **Then** é sinalizado; **Given** espaço inativo, **Then** a reserva é impedida.
3. **CA-06.3** — **Given** início passado, fim igual ou anterior ao início, intervalo em dias locais diferentes ou fora do funcionamento, **Then** é rejeitado, sem reserva registrada.
4. **CA-06.4** — **Given** sobreposição total ou parcial com reserva confirmada do mesmo espaço, **Then** é rejeitado como conflito, sem alterar reservas existentes.
5. **CA-06.5** — **Given** reservas adjacentes (fim de uma igual ao início de outra), reservas canceladas ou reservas de espaços distintos, **Then** não há conflito.
6. **CA-06.6** — **Given** duas solicitações válidas e conflitantes para o mesmo espaço e período, sem conflito prévio, **When** competem simultaneamente, **Then** exatamente uma é aceita e a outra rejeitada como conflito; ao final existe uma única reserva confirmada para o intervalo.
7. **CA-06.7** — **Given** qualquer criação, **Then** o responsável vem da identidade autenticada; nenhum campo permite reservar em nome de outra pessoa.

---

### US-07 — Consultar minhas reservas (Priority: P2)

Como usuário, quero acompanhar reservas realizadas anteriormente.

**Why this priority**: dá visibilidade ao histórico pessoal, que também sustenta o cancelamento.

**Independent Test**: com reservas de dois usuários, verificar que cada um vê somente as suas, na listagem e no detalhe.

**Acceptance Scenarios**:

1. **CA-07.1** — **Given** reservas confirmadas e canceladas, futuras e passadas, **When** o usuário lista as suas, **Then** a listagem é paginada e inclui exclusivamente as suas; vale também para administrador (a consulta geral é exclusiva da US-09).
2. **CA-07.2** — **Given** uma reserva do usuário, inclusive cancelada, **Then** ele consulta seus detalhes.
3. **CA-07.3** — **Given** a reserva de outro responsável, **When** consultada individualmente, **Then** o acesso é negado.
4. **CA-07.4** — **Given** nenhuma reserva, **Then** a listagem vazia é uma resposta válida; **Given** reserva inexistente, **Then** é sinalizada.

---

### US-08 — Cancelar minha reserva (Priority: P2)

Como responsável, quero cancelar uma reserva futura para liberar o espaço.

**Why this priority**: libera o espaço e completa o ciclo de vida da reserva.

**Independent Test**: cancelar uma reserva futura própria e reservar o mesmo período com outro usuário; tentar cancelar reserva alheia, já cancelada, em andamento e passada.

**Acceptance Scenarios**:

1. **CA-08.1** — **Given** uma reserva confirmada própria, antes do início (inclusive com o espaço desativado), **When** o responsável cancela, **Then** o registro permanece com status cancelado e o momento do cancelamento.
2. **CA-08.2** — **Given** uma reserva cancelada, **Then** ela não ocupa a disponibilidade de um espaço ativo, e o mesmo período pode ser reservado por outra pessoa se ainda válido.
3. **CA-08.3** — **Given** uma reserva de outra pessoa, **When** um usuário (inclusive administrador) tenta cancelá-la, **Then** é negado.
4. **CA-08.4** — **Given** reserva inexistente, **Then** é sinalizada; **Given** reserva já cancelada, em andamento ou passada, **Then** o cancelamento é rejeitado sem alterar o registro.

---

### US-09 — Consultar reservas administrativas (Priority: P3)

Como administrador, quero consultar reservas de todos os espaços e filtrá-las, para supervisionar a utilização.

**Why this priority**: supervisão; não bloqueia o fluxo principal de reservas.

**Independent Test**: com reservas de vários usuários e espaços, aplicar filtros isolados e combinados como administrador e verificar a negação ao usuário comum.

**Acceptance Scenarios**:

1. **CA-09.1** — **Given** reservas de todos os responsáveis e espaços (inclusive inativos e canceladas), **When** o administrador lista, **Then** a listagem é paginada e traz a identificação necessária para gestão.
2. **CA-09.2** — **Given** filtros por espaço, período de datas e status, **Then** filtros simultâneos se combinam por E lógico.
3. **CA-09.3** — **Given** um período de datas, **Then** entram as reservas cujo intervalo intersecta o período solicitado; sem correspondência, a lista é vazia. Datas inválidas ou invertidas, espaço de filtro inexistente ou status inválido são rejeitados.
4. **CA-09.4** — **Given** um usuário comum, **Then** ele não acessa a listagem administrativa; o acesso administrativo não concede autorização para cancelar reserva alheia.

---

### Edge Cases

#### Intervalos — espaço aberto das 08:00 às 18:00, com reserva confirmada 10:00–11:00

Considere data futura, mesmo espaço, usuário autenticado e demais campos válidos.

| Solicitação | Esperado |
|---|---|
| 09:00–10:00 | Permitida (adjacente) |
| 09:30–10:30 | Conflito |
| 10:00–11:00 | Conflito |
| 10:15–10:45 | Conflito (contida) |
| 10:30–11:30 | Conflito |
| 09:00–12:00 | Conflito (contém a existente) |
| 11:00–12:00 | Permitida (adjacente) |
| 08:00–09:00 | Permitida (abertura inclusiva) |
| 17:00–18:00 | Permitida (até o fechamento) |
| 07:59–09:00 / 17:00–18:01 | Rejeitada (funcionamento) |
| 12:00–12:00 / 13:00–12:00 | Rejeitada |
| 17:00–08:00 do dia seguinte | Rejeitada |
| 10:00–11:00 em outro espaço | Permitida se disponível |
| 10:00–11:00 após cancelar a existente | Permitida se ainda futura |

#### Outros casos

- Espaço completamente livre, completamente ocupado ou com múltiplas reservas adjacentes: disponibilidade correta, sem intervalos negativos ou de duração zero.
- Usuário comum tenta atribuir perfil administrativo ou reservar por outra pessoa: rejeitar.
- Dia atual com funcionamento parcialmente decorrido: a disponibilidade não indica horários já passados como livres.
- Cancelamento repetido, de reserva já iniciada, alheia ou inexistente: rejeitar sem efeitos indevidos.
- Duas criações simultâneas, inclusive parcialmente sobrepostas: no máximo uma confirmação no intervalo conflitante; em espaços distintos não há restrição cruzada.
- Mudança de estado ou de horário do espaço concorrente com a criação de reserva: o resultado deve ser coerente com alguma ordem válida das operações; não se permite reserva nova em espaço já desativado nem fora do horário vigente.

## Requirements *(mandatory)*

### Regras de negócio

| ID | Regra | Critérios relacionados |
|---|---|---|
| RN-01 | Somente autenticados reservam. | CA-02.5, CA-06.1 |
| RN-02 | Espaços inativos não recebem reservas novas. | CA-03.5, CA-06.2 |
| RN-03 | Início não pode estar no passado (considera o instante atual real). | CA-06.3 |
| RN-04 | Fim posterior ao início. | CA-06.3 |
| RN-05 | Respeitar funcionamento. | CA-03.6, CA-05.1, CA-06.3 |
| RN-06 | Reservas confirmadas do mesmo espaço não se sobrepõem. | CA-06.4, CA-06.5 |
| RN-07 | Canceladas não bloqueiam disponibilidade. | CA-05.2, CA-08.2 |
| RN-08 | Somente o responsável cancela. | CA-08.3 |
| RN-09 | Concorrência não pode permitir conflitos. | CA-06.6 |
| RN-10 | Canceladas permanecem no histórico. | CA-07.1, CA-08.1 |
| RN-11 | Início e fim pertencem ao mesmo dia local. | CA-06.3 |
| RN-12 | Somente administradores gerenciam espaços. | CA-03.4 |
| RN-13 | Cadastro sem elevação de perfil e identidade não forjável. | CA-01.3, CA-06.7 |
| RN-14 | Cancelamento apenas antes do início. | CA-08.1, CA-08.4 |

### Regra de sobreposição e concorrência

Em um mesmo espaço, duas reservas confirmadas conflitam se o novo início for anterior ao fim existente **e** o novo fim for posterior ao início existente. Intervalos são do tipo [início, fim): o instante final é exclusivo para fins de conflito.

Uma consulta de disponibilidade isolada não autoriza criar uma reserva sem revalidação no momento da gravação. A regra vale para operações concorrentes, não apenas sequenciais. A estratégia técnica de proteção é definida no plano, não nesta especificação.

### Functional Requirements

**Contas e sessão (US-01, US-02)**

- **FR-001**: O sistema MUST permitir que um visitante crie uma conta comum com nome, e-mail válido e senha válida (CA-01.1).
- **FR-002**: O sistema MUST rejeitar cadastros com dados ausentes, e-mail inválido ou duplicado (case-insensitive) ou senha inválida, sem criar conta (CA-01.2).
- **FR-003**: O sistema MUST rejeitar qualquer tentativa de definir perfil no cadastro e MUST NOT criar administradores por cadastro público (CA-01.3, RN-13).
- **FR-004**: O sistema MUST proteger a credencial do usuário e MUST NOT revelar senha nem sua forma protegida em nenhuma resposta (CA-01.4).
- **FR-005**: O sistema MUST autenticar credenciais corretas e emitir uma credencial de acesso (CA-02.1).
- **FR-006**: O sistema MUST rejeitar credenciais incorretas com mensagem genérica e MUST limitar tentativas excessivas (CA-02.2).
- **FR-007**: O sistema MUST permitir ao usuário autenticado consultar apenas sua própria identificação, sem campos sensíveis (CA-02.3).
- **FR-008**: O sistema MUST permitir encerrar a sessão, invalidando somente a credencial usada nela (CA-02.4).
- **FR-009**: O sistema MUST negar toda operação protegida sem credencial válida (CA-02.5, RN-01).

**Espaços (US-03, US-04)**

- **FR-010**: O administrador MUST poder cadastrar espaços com nome, descrição opcional, capacidade inteira positiva e horários de abertura e encerramento (abertura anterior ao encerramento); o espaço inicia ativo (CA-03.1).
- **FR-011**: O sistema MUST rejeitar dados de espaço ausentes ou inválidos sem persistência parcial (CA-03.2).
- **FR-012**: O administrador MUST poder editar dados de um espaço e ativá-lo ou desativá-lo; espaço inexistente MUST ser sinalizado (CA-03.3).
- **FR-013**: O sistema MUST negar a usuários comuns qualquer operação de gestão de espaços (CA-03.4, RN-12).
- **FR-014**: A desativação MUST preservar as reservas existentes e seu histórico, e MUST impedir novas reservas até a reativação (CA-03.5, RN-02).
- **FR-015**: O sistema MUST rejeitar alteração de horário que deixaria reserva confirmada futura ou em andamento fora do funcionamento, mantendo o horário anterior; capacidade e descrição MUST NOT alterar reservas anteriores (CA-03.6, RN-05).
- **FR-016**: O sistema MUST listar e detalhar espaços ativos para usuários comuns e todos os espaços para administradores (CA-04.1).
- **FR-017**: O sistema MUST tratar como recurso inexistente a consulta individual de espaço inexistente ou inativo por usuário comum (CA-04.2).
- **FR-018**: A consulta de espaços MUST exibir nome, descrição, capacidade, horário de funcionamento e estado, sem dados pessoais de reservas (CA-04.3).
- **FR-019**: O sistema MUST NOT permitir a exclusão definitiva de espaços (fora do escopo).

**Disponibilidade (US-05)**

- **FR-020**: O sistema MUST informar, para espaço ativo e data de hoje ou futura, o horário de funcionamento e os intervalos ocupados e livres em ordem cronológica, sem sobreposição entre livres (CA-05.1).
- **FR-021**: Para a data de hoje, o sistema MUST excluir o tempo passado e arredondar o primeiro horário livre para cima até o próximo minuto inteiro quando necessário (10:15:30 → 10:16:00; 10:15:00 permanece 10:15:00), respeitando reservas e funcionamento (CA-05.1).
- **FR-022**: Somente reservas confirmadas do espaço consultado MUST ocupar intervalos; canceladas e de outros espaços MUST NOT (CA-05.2, RN-07).
- **FR-023**: Em dia sem reservas o funcionamento restante MUST ser livre; sem período livre, a lista de livres MUST ser vazia, sem intervalos negativos ou de duração zero (CA-05.3).
- **FR-024**: O sistema MUST rejeitar data ausente, inválida ou passada; MUST responder recurso inexistente (404) para espaço inexistente em qualquer perfil e para espaço inativo consultado por usuário comum; MUST responder conflito de estado (409) para espaço inativo consultado por administrador; MUST NOT revelar nomes de outros responsáveis (CA-05.4).
- **FR-025**: A criação de reserva MUST sempre revalidar a disponibilidade, não confiando na consulta prévia (CA-05.5).

**Reservas (US-06 a US-09)**

- **FR-026**: O sistema MUST criar reserva confirmada, vinculada à identidade autenticada, quando o espaço está ativo, o período não é passado, está dentro do funcionamento, o início é anterior ao fim e não há conflito (CA-06.1, RN-01 a RN-05).
- **FR-027**: O sistema MUST sinalizar espaço inexistente e MUST impedir reserva em espaço inativo (CA-06.2, RN-02).
- **FR-028**: O sistema MUST rejeitar início passado (comparado ao instante atual real), fim igual ou anterior ao início, intervalos em dias locais diferentes e intervalos fora do funcionamento, sem registrar reserva (CA-06.3, RN-03, RN-04, RN-05, RN-11).
- **FR-029**: O sistema MUST rejeitar como conflito qualquer sobreposição total ou parcial com reserva confirmada do mesmo espaço, sem alterar reservas existentes (CA-06.4, RN-06).
- **FR-030**: Reservas adjacentes, canceladas e de espaços distintos MUST NOT caracterizar conflito (CA-06.5).
- **FR-031**: Sob solicitações simultâneas conflitantes, o sistema MUST aceitar exatamente uma e rejeitar a outra como conflito, mantendo uma única reserva confirmada para o intervalo (CA-06.6, RN-09).
- **FR-032**: O responsável MUST ser sempre a identidade autenticada; o sistema MUST NOT aceitar campo que permita reservar em nome de outra pessoa (CA-06.7, RN-13).
- **FR-033**: A mudança de estado ou de horário de um espaço concorrente com a criação de reserva MUST produzir resultado coerente com alguma ordem válida das operações (casos de borda de concorrência).
- **FR-034**: O sistema MUST listar, de forma paginada, apenas as reservas do usuário autenticado (confirmadas e canceladas, futuras e passadas), inclusive para administradores (CA-07.1, RN-10).
- **FR-035**: O usuário MUST poder consultar detalhes de reserva própria, inclusive cancelada; MUST ser negado o acesso à reserva de outro responsável; lista vazia é válida e reserva inexistente MUST ser sinalizada (CA-07.2, CA-07.3, CA-07.4).
- **FR-036**: O responsável MUST poder cancelar sua reserva confirmada antes do início, inclusive com espaço desativado; o registro MUST permanecer com status cancelado e o momento do cancelamento (CA-08.1, RN-10, RN-14).
- **FR-037**: Reserva cancelada MUST deixar de ocupar a disponibilidade de espaço ativo (CA-08.2, RN-07).
- **FR-038**: O sistema MUST negar o cancelamento de reserva alheia, inclusive por administrador (CA-08.3, RN-08).
- **FR-039**: O sistema MUST sinalizar reserva inexistente e MUST rejeitar o cancelamento de reserva já cancelada, em andamento ou passada, sem alterar o registro (CA-08.4, RN-14).
- **FR-040**: O administrador MUST poder listar, de forma paginada, reservas de todos os responsáveis e espaços, inclusive inativos e canceladas, com a identificação necessária para gestão e sem segredos (CA-09.1).
- **FR-041**: A listagem administrativa MUST aceitar filtros por espaço, período de datas e status, combinados por E lógico; cada filtro é opcional, e para filtrar por período os dois limites MUST ser informados (CA-09.2).
- **FR-042**: O filtro de período MUST incluir reservas cujo intervalo intersecta o período, com datas inicial e final inclusivas em calendário local; MUST rejeitar datas inválidas ou invertidas, espaço de filtro inexistente e status inválido (CA-09.3).
- **FR-043**: O sistema MUST negar a listagem administrativa a usuários comuns, e o acesso administrativo MUST NOT conceder autorização para cancelar reserva alheia (CA-09.4).

**Transversais**

- **FR-044**: O sistema MUST diferenciar, nas respostas, conflitos de reserva e de estado de dados de entrada inválidos.
- **FR-045**: O sistema MUST aceitar horários com offset válido na entrada e normalizá-los para America/Fortaleza ao aplicar as regras de calendário e de funcionamento (decisão 10.2-4).
- **FR-046**: O sistema MUST validar dados, datas e permissões no servidor, sem aceitar identidade ou perfil informados pelo cliente como fonte de autorização.

### Key Entities *(include if feature involves data)*

- **Usuário**: pessoa autenticável. Atributos: identificador, nome, e-mail único (sem distinção de maiúsculas), credencial protegida, perfil (comum ou administrador).
- **Espaço**: local reservável. Atributos: identificador, nome, descrição (opcional), capacidade de pessoas (limite físico, não contagem de participantes), horário de abertura, horário de encerramento (iguais todos os dias, precisão de minuto), status (ativo ou inativo).
- **Reserva**: ocupação de um espaço por um responsável em um intervalo. Atributos: identificador, espaço, responsável, início, fim, status (confirmada ou cancelada), registro de criação e, quando aplicável, de cancelamento. A passagem do tempo não gera um terceiro status persistido; uma reserva confirmada é futura, em andamento ou passada conforme o instante atual. O cancelamento não exclui a reserva.
- **Relações**: um usuário tem muitas reservas; um espaço tem muitas reservas; uma reserva pertence a exatamente um usuário e um espaço.

## Decisões de detalhamento aprovadas

Aprovadas por Laiendes Santana em `docs/sdd/SPECIFICATION.md`, seção 10; fazem parte desta especificação.

**10.1 — Decisões originais (confirmadas)**

1. Fuso único America/Fortaleza; dias locais e funcionamento igual todos os dias da semana; horários em precisão de minuto, sem duração mínima além de 1 minuto.
2. Nome, e-mail case-insensitive e senha com no mínimo 8 caracteres (confirmação de senha na entrada); descrição de espaço opcional; sem telefone.
3. Intervalos não atravessam meia-noite; abertura anterior ao fechamento no mesmo dia; abertura inclusiva, término pode coincidir com o fechamento.
4. Cancelamento somente antes do início; administração não cancela em nome de terceiros; não existe estado concluído persistido.
5. Edição de funcionamento que conflite com reservas confirmadas ainda não encerradas é rejeitada; desativar preserva reservas prévias; alterações de horário respeitam o histórico.
6. Filtros administrativos: datas inicial e final inclusivas em calendário local, convertidas em intervalo até o início do dia posterior à data final; reservas que intersectam o período entram; cada filtro é opcional, mas o período exige os dois limites.
7. Conflitos de reserva e de estado são diferenciados de dados inválidos; usuário comum vê apenas espaços ativos; demais reservas são privadas; a listagem administrativa identifica responsáveis sem segredos.

**10.2 — Decisões complementares**

1. Todas as decisões da 10.1 estão confirmadas.
2. Senha com no mínimo 8 caracteres, sem regras adicionais de complexidade.
3. Reservas têm precisão de minuto, mas a validação considera o instante atual real; na disponibilidade de hoje, o primeiro horário livre é arredondado para o próximo minuto inteiro quando necessário (10:15:30 → 10:16:00; 10:15:00 sem arredondamento).
4. Offsets válidos são aceitos e os instantes são normalizados para America/Fortaleza ao aplicar regras de calendário e funcionamento.
5. Nenhum usuário, inclusive administrador, consulta a disponibilidade de espaços inativos.
6. Reservas pessoais retornam apenas as do usuário autenticado, inclusive administrador; a consulta geral é exclusiva da listagem administrativa.
7. Respostas: consulta individual de espaço inexistente ou inativo por usuário comum → 404; disponibilidade de espaço inexistente (qualquer perfil) → 404; disponibilidade de espaço inativo por usuário comum → 404; por administrador → 409.
8. A alteração de funcionamento considera reservas confirmadas futuras e em andamento.
9. A estratégia técnica de proteção contra concorrência é definida e justificada no plano.
10. Os endpoints sugeridos no README podem ser ajustados no plano, com justificativa e aprovação.
11. O gerenciamento de espaços não inclui exclusão definitiva.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: Em 100% dos cenários testados de reservas confirmadas no mesmo espaço, nenhuma sobreposição é aceita, inclusive quando duas solicitações conflitantes chegam simultaneamente (exatamente uma confirmada e uma rejeitada).
- **SC-002**: Todos os 42 critérios de aceite (CA-01.1 a CA-09.4) possuem evidência verificável, por teste automatizado ou, quando necessário, verificação manual registrada; nenhum critério fica sem cobertura.
- **SC-003**: Todos os casos de borda de intervalo da tabela de referência produzem o resultado esperado (permitida, conflito ou rejeitada).
- **SC-004**: Nenhuma resposta ao usuário comum expõe dados pessoais de outros responsáveis, senha, sua forma protegida ou credenciais, em nenhum fluxo de disponibilidade ou histórico pessoal.
- **SC-005**: Um avaliador consegue completar o fluxo completo de demonstração (administrador cadastra espaço; dois usuários se cadastram; reserva válida; conflito rejeitado; reserva adjacente aceita; cancelamento libera o horário) usando apenas a documentação interativa da API.
- **SC-006**: Em 100% das tentativas de operação sem permissão (usuário comum em gestão de espaços ou listagem administrativa, cancelamento de reserva alheia por qualquer perfil, reserva em nome de terceiros), a operação é negada sem alterar dados.

## Fora do escopo

Pagamentos; recorrência; lista de espera; notificações por e-mail; Google Calendar ou outras integrações externas (exceto ferramentas de desenvolvimento); aplicativo mobile; sistema multiempresa; frontend próprio; cadastro de participantes; exclusão definitiva de espaços e reservas; edição ou reagendamento de reserva (cancelar e criar nova); transferência de responsável; cadastro público de administrador; recuperação ou verificação de senha; feriados, escalas por dia da semana e horários especiais; refresh tokens; relatórios analíticos.

Não inventar requisitos ou testes para itens fora do escopo.

## Assumptions

- A aplicação atende uma única organização e um único fuso de negócio (America/Fortaleza); não há SLA comercial, pagamento ou meta de carga arbitrária.
- O administrador inicial é provisionado por mecanismo controlado definido no plano técnico, nunca por cadastro público.
- A demonstração usa a interface de documentação interativa da API; não há interface de negócio própria.
- A capacidade do espaço é um limite físico informativo; não há contagem de participantes nesta versão.
- Detalhes de formato de erro, nomes de campos, endpoints, paginação e serialização temporal são definidos no plano técnico, dentro dos limites da constituição.
- O MVP é pronto quando US-01 a US-09 e seus critérios estão atendidos, não há sobreposição de reservas confirmadas, as permissões foram validadas, os testes aprovados passam, a documentação interativa permite executar o fluxo completo e Laiendes Santana aprovou a entrega.
