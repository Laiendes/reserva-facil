# ReservaFácil — Especificação funcional do MVP

**Versão:** 1.0 | **Responsável:** Laiendes Santana | **Nível SDD:** Spec First  
**Finalidade:** base de requisitos para `/speckit-specify`. O documento descreve o que a aplicação deve realizar e por quê; detalhes de infraestrutura, esquema físico, endpoints e mecanismos de concorrência ficarão no plano técnico. As decisões de detalhamento da seção 10 foram confirmadas por Laiendes Santana e estão registradas como aprovadas.

## 1. Contexto e objetivo

Empresas que compartilham salas de reunião e outros espaços precisam evitar conflitos, consultar horários livres e manter histórico de seus agendamentos. O ReservaFácil oferece uma forma centralizada de administrar espaços e reservas. O resultado essencial é a impossibilidade de duas reservas confirmadas se sobreporem no mesmo espaço, mesmo sob solicitações simultâneas.

O MVP é uma API para uma única organização. A demonstração será feita por interface de documentação da API; não haverá interface de negócio própria.

## 2. Atores e permissões

| Ação | Visitante | Usuário comum | Administrador |
|---|---|---|---|
| Cadastrar conta comum / autenticar | Sim | — | — |
| Identificar a própria conta / sair | Não | Sim | Sim |
| Listar espaços e consultar detalhes | Não | Sim (ativos) | Sim (todos) |
| Consultar disponibilidade | Não | Sim (ativos) | Sim (ativos; espaço inativo resulta em conflito, ver seção 10.2) |
| Cadastrar, editar, ativar ou desativar espaços | Não | Não | Sim |
| Criar reserva | Não | Sim | Sim |
| Listar e consultar próprias reservas | Não | Sim | Sim |
| Cancelar própria reserva elegível | Não | Sim | Sim |
| Listar todas as reservas e aplicar filtros administrativos | Não | Não | Sim |
| Cancelar reserva de outra pessoa | Não | Não | Não |

Um administrador possui também as permissões de usuário comum. O cadastro público não permite promoção de perfil. Administrador inicial é provisionado de maneira controlada, conforme plano técnico.

## 3. Dados do domínio (conceituais)

| Entidade | Informações necessárias |
|---|---|
| Usuário | Identificador, nome, e-mail único, credencial protegida, perfil (comum ou administrador) |
| Espaço | Identificador, nome, descrição, capacidade de pessoas, horário de abertura, horário de encerramento, status (ativo/inativo) |
| Reserva | Identificador, espaço, responsável, início, fim, status (confirmada/cancelada), registro de criação e de cancelamento quando aplicável |

Reserva confirmada pode ser futura, em andamento ou passada de acordo com a data/hora; não existe um terceiro status persistido apenas para indicar a passagem do tempo. Cancelamento não exclui a reserva. A capacidade informa o limite físico do espaço; não é contagem de participantes neste MVP.

## 4. Histórias de usuário e critérios de aceite

Os identificadores abaixo devem ser preservados nos artefatos gerados ou mapeados de forma explícita para os IDs do Spec Kit. Critérios são verificáveis; a solução técnica será definida depois.

### US-01 — Cadastrar conta comum

Como visitante, quero criar minha conta para poder reservar espaços.

- **CA-01.1:** QUANDO informar nome, e-mail válido ainda não cadastrado e senha válida, O SISTEMA DEVE criar uma conta comum.
- **CA-01.2:** QUANDO faltarem dados, o e-mail for inválido/duplicado (inclusive variação de maiúsculas) ou a senha for inválida, DEVE rejeitar o cadastro sem criar conta.
- **CA-01.3:** QUANDO a solicitação tentar definir perfil administrativo, DEVE rejeitar esse campo e jamais criar administrador por essa via.
- **CA-01.4:** A credencial deve ser protegida; dados de resposta jamais revelam senha ou hash.

### US-02 — Acessar e encerrar minha sessão

Como usuário, quero autenticar-me, identificar minha conta e sair, para proteger meus dados.

- **CA-02.1:** Credenciais corretas resultam em credencial de acesso válida para operações autorizadas.
- **CA-02.2:** Credenciais incorretas resultam em rejeição genérica, sem indicar se a conta existe; tentativas excessivas são limitadas.
- **CA-02.3:** Com credencial válida, consigo consultar somente minha identificação (sem campos sensíveis).
- **CA-02.4:** Após sair, a credencial usada na sessão deixa de ser aceita; outras sessões não são revogadas por esse logout.
- **CA-02.5:** Sem credencial válida, operações protegidas são negadas (aplica-se a todos os módulos).

### US-03 — Gerenciar espaços

Como administrador, quero cadastrar, editar e controlar o status dos espaços, para organizar a infraestrutura disponível.

- **CA-03.1:** Administrador consegue cadastrar espaço válido (nome, descrição opcional, capacidade inteira positiva, abertura anterior ao encerramento). Espaço inicia ativo.
- **CA-03.2:** Dados ausentes/inválidos são rejeitados, sem persistência parcial.
- **CA-03.3:** Administrador consegue editar dados válidos e ativar/desativar espaço existente. Espaço inexistente é sinalizado.
- **CA-03.4:** Usuário comum não consegue realizar nenhuma operação de gestão.
- **CA-03.5:** Desativar não cancela nem apaga reservas já registradas; impede novas reservas até reativação. Histórico permanece consultável.
- **CA-03.6:** Uma alteração no horário de um espaço que deixaria reserva confirmada ainda não encerrada fora do seu horário de funcionamento deve ser rejeitada; horário anterior permanece. Capacidade e descrição não alteram reservas anteriores.

### US-04 — Consultar espaços

Como usuário, quero encontrar espaços para decidir qual reservar.

- **CA-04.1:** Usuário comum lista espaços ativos e consulta detalhes de um espaço ativo; administrador consegue listar e consultar também os inativos.
- **CA-04.2:** Espaço inexistente ou inativo não acessível ao usuário comum não retorna detalhes; a consulta individual é sinalizada como recurso inexistente (decisão 7 da seção 10.2).
- **CA-04.3:** A consulta inclui nome, descrição, capacidade, horário de funcionamento e estado, sem dados pessoais de reservas.

### US-05 — Consultar disponibilidade

Como usuário, quero visualizar os horários ocupados e livres de um espaço para escolher um período válido.

- **CA-05.1:** Ao informar espaço ativo e data de hoje ou futura, recebo o horário de funcionamento e os intervalos ocupados e livres, ordenados cronologicamente. Intervalos livres são calculados sem sobreposição e excluem tempo passado quando a data é hoje. Nesse caso, o primeiro horário livre é o instante atual arredondado para cima até o próximo minuto inteiro, respeitando as demais reservas e o funcionamento do espaço: às 10:15:30, o primeiro horário livre possível é 10:16:00; às 10:15:00 exatos, não há arredondamento e o primeiro horário livre possível é 10:15:00.
- **CA-05.2:** Reservas confirmadas do espaço ocupam seus intervalos; reservas canceladas e reservas de outros espaços não ocupam.
- **CA-05.3:** Em dia sem reservas, o período de funcionamento ainda não passado é livre; quando não há período livre, devolver lista vazia.
- **CA-05.4:** Data ausente, inválida ou passada deve ser rejeitada. Espaço inexistente/inativo é indisponível para consulta, para qualquer perfil, inclusive administrador (decisões 5 e 7 da seção 10.2). Espaço inexistente, qualquer que seja o perfil: recurso inexistente (HTTP 404). Espaço inativo consultado por usuário comum: recurso inexistente (HTTP 404). Espaço inativo consultado por administrador: conflito de estado (HTTP 409). Não revelar nomes de outros responsáveis.
- **CA-05.5:** A resposta é uma fotografia do momento, não uma garantia de reserva. A criação sempre revalida disponibilidade.

### US-06 — Criar reserva

Como usuário autenticado, quero reservar um espaço por um intervalo válido.

- **CA-06.1:** Para espaço ativo, período ainda não passado, dentro dos horários permitidos, início anterior ao fim e sem conflito, o sistema cria reserva confirmada vinculada à minha identidade.
- **CA-06.2:** Identificador inexistente é sinalizado; espaço inativo impede a reserva.
- **CA-06.3:** Início passado, fim igual/anterior ao início, intervalo em dias diferentes ou fora do funcionamento são rejeitados, sem reserva registrada.
- **CA-06.4:** Uma sobreposição total ou parcial com reserva confirmada do mesmo espaço é rejeitada, sem alterar reservas existentes.
- **CA-06.5:** Reservas adjacentes (fim de uma igual ao início de outra), reservas canceladas e reservas de espaços distintos não caracterizam conflito.
- **CA-06.6:** Se duas solicitações válidas conflitantes competirem pelo mesmo espaço e período, sem conflito prévio, exatamente uma deve ser aceita e a outra rejeitada como conflito. Ao final existe uma única reserva confirmada para o intervalo.
- **CA-06.7:** O responsável vem da identidade autenticada; não aceitar campo que permita reservar em nome de outra pessoa.

### US-07 — Consultar minhas reservas

Como usuário, quero acompanhar reservas realizadas anteriormente.

- **CA-07.1:** A listagem paginada inclui exclusivamente minhas reservas confirmadas e canceladas, futuras e passadas. Isso vale também para administrador: a consulta geral é exclusiva da listagem administrativa (US-09).
- **CA-07.2:** Posso consultar detalhes de uma reserva minha, inclusive cancelada.
- **CA-07.3:** Não consigo consultar a reserva de outro responsável pela consulta individual pessoal (administração possui apenas sua listagem autorizada).
- **CA-07.4:** Listagem vazia é uma resposta válida; reserva inexistente é sinalizada.

### US-08 — Cancelar minha reserva

Como responsável, quero cancelar uma reserva futura para liberar o espaço.

- **CA-08.1:** O responsável pode cancelar sua reserva confirmada antes do início, inclusive se o espaço foi desativado. O registro permanece com status cancelado e momento do cancelamento.
- **CA-08.2:** Reserva cancelada não ocupa a disponibilidade de um espaço ativo; mesmo período pode ser reservado por outra pessoa se ainda válido.
- **CA-08.3:** Outra pessoa, inclusive administrador, não pode cancelar reserva que não lhe pertence.
- **CA-08.4:** Reserva inexistente é sinalizada; cancelar reserva já cancelada, em andamento ou passada é rejeitado sem alterar o registro.

### US-09 — Consultar reservas administrativas

Como administrador, quero consultar reservas de todos os espaços e filtrá-las, para supervisionar a utilização.

- **CA-09.1:** A listagem paginada inclui reservas de todos os responsáveis e espaços, inclusive inativos e canceladas, com identificação necessária para gestão.
- **CA-09.2:** Posso filtrar por espaço, período de datas e status; filtros simultâneos combinam-se por E lógico.
- **CA-09.3:** Período inclui reservas cujo intervalo intersecta o intervalo das datas solicitadas; sem correspondência, lista vazia. Datas inválidas ou invertidas, espaço de filtro inexistente ou status inválido são rejeitados.
- **CA-09.4:** Usuário comum não acessa a listagem administrativa. O acesso não concede autorização para cancelar reserva alheia.

## 5. Regras de negócio e rastreabilidade

| ID | Regra | Critérios relacionados |
|---|---|---|
| RN-01 | Somente autenticados reservam. | CA-02.5, CA-06.1 |
| RN-02 | Espaços inativos não recebem reservas novas. | CA-03.5, CA-06.2 |
| RN-03 | Início não pode estar no passado. | CA-06.3 |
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

### Regra de sobreposição

Em um mesmo espaço, duas reservas confirmadas conflitam se o novo início for anterior ao fim existente **e** o novo fim for posterior ao início existente. Intervalos são do tipo [início, fim), isto é, o instante final é exclusivo para fins de conflito.

Uma consulta de disponibilidade isolada não autoriza inserir uma reserva sem revalidação no momento de gravar. A regra vale para operações concorrentes, não apenas sequenciais.

## 6. Casos de borda

### Espaço aberto das 08:00 às 18:00, com reserva confirmada 10:00–11:00

Considere data futura, mesmo espaço, usuário autenticado e demais campos válidos.

| Solicitação | Esperado |
|---|---|
| 09:00–10:00 | Permitida (adjacente) |
| 09:30–10:30 | Conflito |
| 10:00–11:00 | Conflito |
| 10:15–10:45 | Conflito parcial/contida |
| 10:30–11:30 | Conflito |
| 09:00–12:00 | Conflito (contém existente) |
| 11:00–12:00 | Permitida (adjacente) |
| 08:00–09:00 | Permitida (abertura inclusiva) |
| 17:00–18:00 | Permitida (até fechamento) |
| 07:59–09:00 / 17:00–18:01 | Rejeitada (funcionamento) |
| 12:00–12:00 / 13:00–12:00 | Rejeitada |
| 17:00–08:00 no outro dia | Rejeitada |
| 10:00–11:00 em outro espaço | Permitida se disponível |
| 10:00–11:00 após cancelar a existente | Permitida se ainda futura |

### Outros casos

- Espaço completamente livre, completamente ocupado ou com múltiplas reservas adjacentes: disponibilidade correta, sem intervalos negativos ou com duração zero.
- Usuário comum tenta atribuir perfil administrativo ou reservar por outra pessoa: rejeitar.
- Dia atual com funcionamento parcialmente decorrido: disponibilidade não indica horários já passados como livres.
- Cancelamento repetido, reserva já iniciada, reserva alheia e reserva inexistente: rejeitar sem efeitos indevidos.
- Duas criações simultâneas, inclusive parcialmente sobrepostas: uma confirmação no máximo no intervalo conflitante; em espaços distintos não há restrição cruzada.
- Concorrência entre mudança de estado/horário do espaço e criação da reserva: resultado coerente com alguma ordem válida das operações; não permitir reserva nova em espaço já desativado ou fora do horário vigente.

## 7. Restrições e resultados mensuráveis

- Interface de API autenticada, respostas consistentes e documentação interativa para uso e demonstração.
- Nenhum usuário comum obtém informações pessoais de outro responsável pela disponibilidade ou pelo histórico pessoal.
- Todos os critérios de aceite devem ter evidência verificável, por testes automatizados e, quando necessário (documentação e demonstração), verificação manual registrada.
- O cenário concorrente é obrigatório; não declarar que passou sem executar o teste apropriado.
- A aplicação atende uma única organização e um fuso de negócio. Não há SLA comercial, pagamento ou meta de carga arbitrária para este MVP.

## 8. Fora do escopo

Pagamentos; recorrência; lista de espera; notificações por e-mail; Google Calendar ou outras integrações externas (exceto ferramentas de desenvolvimento); aplicativo mobile; sistema multiempresa; frontend próprio; cadastro de participantes; exclusão definitiva de espaços e reservas; edição/reagendamento de reserva (cancelar e criar nova); transferência de responsável; cadastro público de administrador; recuperação/verificação de senha; feriados, escalas por dia da semana e horários especiais; refresh tokens; relatórios analíticos.

Não inventar requisitos ou testes para itens fora do escopo.

## 9. Aceite do MVP

O MVP está pronto quando US-01 a US-09 e seus critérios foram atendidos, não há sobreposição de reservas confirmadas no mesmo espaço, as permissões foram validadas, todos os testes aprovados passam, a documentação interativa permite executar o fluxo completo e Laiendes aprovou a entrega.

## 10. Decisões de detalhamento aprovadas

**Status:** aprovadas por Laiendes Santana. Se houver mudança futura, alterar primeiro este documento e refletir nos artefatos derivados. Esta seção não define decisões de implementação; essas pertencem ao plano técnico.

### 10.1. Decisões da versão original (confirmadas)

1. Fuso único America/Fortaleza; dias locais e funcionamento igual todos os dias da semana; horários em precisão de minuto, sem duração mínima além de 1 minuto.
2. Cadastro de nome, e-mail case-insensitive e senha com no mínimo 8 caracteres (confirmação de senha na entrada); descrição de espaço opcional. Não exigir telefone.
3. Intervalos não atravessam meia-noite; horários de abertura anteriores ao fechamento no mesmo dia. Abertura inclusiva; término pode coincidir com fechamento.
4. Cancelamento somente antes do início; não permitir administração cancelar em nome de terceiros. Não criar estado concluído persistido.
5. Quando a edição de funcionamento conflitar com reservas confirmadas ainda não encerradas, rejeitar a mudança. Desativar preserva reservas prévias. Alterações de horário respeitam o histórico.
6. Filtros administrativos: datas inicial/final inclusivas em calendário local, convertidas em intervalo até início do dia posterior à data final; reservas que intersectam esse período entram no resultado. Cada filtro é opcional; para filtrar período, os dois limites devem ser informados.
7. Conflitos de reserva e de estado são diferenciados de dados de entrada inválidos no contrato da API. Usuário comum vê apenas espaços ativos; demais reservas são privadas. A listagem administrativa identifica responsáveis sem segredos.

### 10.2. Decisões complementares aprovadas

1. **Seção 10.1:** todas as decisões acima estão confirmadas.
2. **Senha:** mínimo de 8 caracteres, sem regras adicionais de complexidade neste MVP.
3. **Instante atual e precisão:** as reservas têm precisão de minuto, mas a validação de "início não passado" (RN-03) considera o instante atual real. Na consulta de disponibilidade de hoje, o primeiro horário livre é arredondado para o próximo minuto inteiro quando necessário (às 10:15:30, a partir de 10:16:00; às 10:15:00 exatos, sem arredondamento).
4. **Offsets:** são aceitos offsets válidos na entrada. Os instantes são normalizados para America/Fortaleza ao aplicar as regras de calendário (mesmo dia local, RN-11) e de funcionamento (RN-05).
5. **Disponibilidade de espaço inativo:** nenhum usuário, inclusive administrador, consulta a disponibilidade de espaços inativos.
6. **Reservas pessoais:** a listagem e a consulta pessoais (US-07) retornam apenas reservas do usuário autenticado, inclusive quando ele é administrador. A consulta geral é exclusiva da listagem administrativa (US-09).
7. **Respostas de recurso inexistente ou inativo:**
   - Consulta individual (detalhes) de espaço inexistente ou inativo por usuário comum: recurso inexistente (HTTP 404).
   - Consulta de disponibilidade de espaço inexistente, independentemente do perfil: recurso inexistente (HTTP 404).
   - Consulta de disponibilidade de espaço inativo por usuário comum: recurso inexistente (HTTP 404).
   - Consulta de disponibilidade de espaço inativo por administrador: conflito de estado (HTTP 409).
8. **Alteração de funcionamento (CA-03.6):** considera as reservas confirmadas futuras e em andamento.
9. **Concorrência:** a estratégia técnica de proteção é definida e justificada no plano (`/speckit-plan`), não nesta especificação.
10. **Endpoints:** os endpoints sugeridos no README podem ser ajustados durante o plano técnico, mediante justificativa e aprovação.
11. **Espaços:** o gerenciamento não inclui exclusão definitiva (já listada como fora do escopo na seção 8).

Não presumir requisitos adicionais.
