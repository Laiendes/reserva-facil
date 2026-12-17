# ReservaFácil Constitution

Esta constituição é derivada de `docs/sdd/CONSTITUTION.md` (v1.0) e preserva seus princípios
obrigatórios. O escopo funcional é definido em `docs/sdd/SPECIFICATION.md`. Os termos MUST,
MUST NOT e SHOULD têm o sentido normativo usual: MUST/MUST NOT são obrigatórios; SHOULD admite
exceção justificada por escrito no plano.

## Core Principles

### I. Escopo e Revisão Humana (NON-NEGOTIABLE)

- O escopo é exclusivamente a API REST ReservaFácil descrita em `SPECIFICATION.md`. É proibido
  produzir frontend próprio, novas funcionalidades, dependências extras ou refatorações fora do
  escopo.
- O gerenciamento de espaços compreende cadastrar, editar, ativar e desativar. A exclusão
  definitiva de espaços e de reservas está fora do escopo e MUST NOT ser implementada. O
  cancelamento de reserva preserva o registro.
- Os artefatos MUST ser produzidos e revisados nesta ordem: constituição, especificação, plano
  técnico, tarefas. Só depois disso pode haver código de negócio. O trabalho MUST parar ao fim de
  cada etapa, e somente Laiendes Santana autoriza o avanço.
- Dúvidas MUST NOT ser transformadas em requisitos inventados. O agente MUST apresentar a
  dúvida, o impacto e as alternativas, e aguardar a decisão. As ambiguidades funcionais são
  resolvidas formalmente na etapa de especificação.
- Quando um requisito mudar antes da entrega, o documento-fonte MUST ser alterado primeiro, e a
  mudança MUST ser refletida nos artefatos derivados.
- O plano MUST deixar claro o que será construído. As tarefas MUST ser pequenas, rastreáveis aos
  critérios de aceite, ordenadas por dependências e verificáveis.
- Commit, push ou qualquer ação destrutiva automática MUST NOT ocorrer sem autorização explícita.

**Racional:** o projeto demonstra Spec Driven Development; a revisão humana entre etapas é o
controle que impede desvio de escopo e requisitos presumidos.

### II. Responsabilidade Única e Arquitetura em Camadas (NON-NEGOTIABLE)

Fluxo obrigatório: `Route → Middleware (quando aplicável) → Form Request → Controller → Service →
Repository → PostgreSQL`. A resposta MUST passar por um API Resource.

- **Controllers** MUST apenas orquestrar a requisição já validada, chamar Services e retornar
  Resources ou respostas apropriadas. MUST NOT conter regras de negócio, consultas nem
  persistência.
- **Form Requests** MUST validar formato, obrigatoriedade e a autorização aplicável. Regras de
  existência ou unicidade que exijam dados MUST usar Repositories (ou mecanismos de validação
  apoiados neles), nunca queries ad hoc. Conflito de reserva é regra de negócio, não validação de
  formulário.
- **Services** MUST concentrar as regras de negócio, a autorização de domínio quando necessária e
  a coordenação das operações. MUST NOT construir queries Eloquent ou Query Builder, persistir
  diretamente, carregar relações por consulta nem manipular conexão SQL. Services MUST solicitar
  ao Repository os dados e a operação atômica de que precisam.
- **Repositories** são os únicos responsáveis por leitura e escrita de dados de negócio,
  consultas, carregamento de relações, persistência e operações transacionais ou locks.
  Migrations, factories e fixtures têm responsabilidades próprias e não são Services nem
  Controllers.
- **Models** MUST limitar-se a relações, casts e invariantes locais simples, sem orquestrar
  serviços, conter consultas de negócio ou persistências implícitas dispersas.
- **API Resources** MUST serializar de forma consistente, MUST NOT expor modelos Eloquent
  diretamente e MUST NOT disparar consultas na serialização; as relações são carregadas no
  Repository. Respostas sem corpo (como 204) e erros do framework são exceções naturais.
- **Policies e Middleware** MUST decidir autorização por identidade e perfil. Consultas de
  negócio necessárias MUST passar pelo Repository.
- Componentes concretos e simples MUST ser preferidos; abstrações desnecessárias MUST NOT ser
  criadas. Dependências MUST ser injetadas; Controllers MUST NOT instanciar Services ou
  Repositories manualmente.

**Racional:** SRP estrito mantém regras de negócio testáveis e isola o acesso a dados em um único
ponto, onde a estratégia de concorrência também reside.

### III. Integridade das Reservas e Segurança (NON-NEGOTIABLE)

- A não sobreposição de reservas confirmadas no mesmo espaço MUST permanecer verdadeira sob
  pedidos simultâneos, inclusive em processos ou instâncias diferentes.
- Consultar a disponibilidade e depois gravar sem proteção atômica MUST NOT ser aceito. O plano
  MUST explicar a estratégia PostgreSQL (por exemplo, lock transacional do espaço com
  revalidação, ou restrição de exclusão apropriada) e o tratamento do conflito. A escolha é
  revisada pelo responsável; esta constituição não a impõe.
- Escritas que alteram o estado relevante do espaço e das reservas (por exemplo, desativação ou
  mudança de horário concorrentes com a criação de reserva) MUST participar da mesma garantia de
  consistência quando necessário.
- A autenticação MUST usar Bearer token do Laravel Sanctum. Identidade e perfil enviados pelo
  cliente MUST NOT ser fonte de autorização. O registro público MUST criar apenas usuário comum;
  o administrador é provisionado por mecanismo local seguro, nunca por cadastro público.
- Senhas MUST usar o hash do framework. Senha, hash, token armazenado, credenciais e outros
  segredos MUST NOT ser expostos. O login MUST ter limitação contra tentativas abusivas, e o
  logout MUST revogar o token da sessão corrente. Refresh token, e-mail de confirmação e
  recuperação de senha estão fora do MVP.
- Dados, datas e permissões MUST ser validados no servidor. A consulta de disponibilidade MUST
  NOT vazar informações pessoais.

**Racional:** o resultado essencial do produto é a impossibilidade de reservas conflitantes;
qualquer garantia que dependa apenas de ordem sequencial de chamadas é insuficiente.

### IV. Convenções de Código e Contratos da API

- Classes, métodos, campos e variáveis MUST ser escritos em inglês. Enums MUST usar o sufixo
  `Enum` no arquivo e na classe (por exemplo, `ReservationStatusEnum`). Testes e suas descrições
  MUST ser escritos em português.
- A API MUST ser REST/JSON com os status: 200 (consultas e edições), 201 (criação), 204 (logout
  sem corpo), 401 (credencial ausente ou inválida), 403 (acesso proibido por perfil ou
  propriedade), 404 (recurso inexistente), 409 (conflito de estado ou de reserva), 422 (entrada
  inválida). Login com credenciais inválidas MUST retornar 401 com mensagem genérica; excesso de
  tentativas MUST retornar 429. O plano MUST definir e documentar um formato de erro consistente.
- Sucesso MUST NOT ser retornado quando a operação falhar. Stack trace e informação sensível
  MUST NOT ser retornados. Listagens de reservas MUST ser paginadas, com contrato e parâmetros
  documentados.
- Política temporal: regras de calendário em America/Fortaleza, horários com offset explícito na
  entrada e armazenamento consistente dos instantes. Os limites funcionais estão em
  `SPECIFICATION.md`.

**Racional:** convenções uniformes tornam o contrato previsível e verificável pelos testes e pela
documentação OpenAPI.

### V. Testes e Qualidade (NON-NEGOTIABLE)

- Os testes MUST usar Pest, com descrições em português, e cobrir exclusivamente os critérios de
  aceite e regras aprovados. Testes Feature MUST cobrir endpoints; Unit é usado quando regras
  isoladas o justificarem.
- Os casos de concorrência MUST usar PostgreSQL real, com conexões ou processos independentes e
  dados previamente confirmados. Uma sequência de chamadas que apenas imita concorrência MUST NOT
  ser aceita como evidência. O cenário concorrente é obrigatório e MUST NOT ser declarado
  aprovado sem ter sido executado.
- O banco de testes MUST ser isolado do banco de desenvolvimento e de demonstração, inclusive na
  CI. Migrations e fixtures de teste MUST NOT poder apagar dados de demonstração. SQLite MUST NOT
  ser usado para validar comportamento específico de PostgreSQL.
- Para cada tarefa, os testes associados MUST ser implementados e o grupo relevante executado. Ao
  finalizar a entrega MUST ser executada a suíte completa, o Pint em modo de verificação e a
  geração da documentação Swagger.
- Todo endpoint aprovado MUST ter exemplos e respostas esperadas na OpenAPI. A interface de
  documentação MUST ser exposta apenas em ambientes autorizados.
- A CI MUST executar o Composer a partir do lockfile, instalar PHP 8.5 e as dependências
  necessárias, aguardar o PostgreSQL e executar testes e Pint. Falhas impedem a conclusão; testes
  MUST NOT ser contornados nem os critérios alterados para encaixar o código.
- Dependências não aprovadas MUST NOT ser usadas, requisitos de plataforma MUST NOT ser
  desabilitados e credenciais MUST NOT ser registradas no Git.

**Racional:** a evidência de conformidade vem de testes executados em PostgreSQL real, não de
simulações.

### VI. Governança Spec First e Critério de Término

- A especificação conduz a implementação inicial (Spec First). Documentos e commits desta
  demonstração MUST ser preservados para evidenciar o processo. Isso não obriga que ajustes
  futuros, após o MVP, sigam Spec Anchored; nível de adoção não deve ser confundido com
  ferramenta.
- Uma entrega só está pronta quando: os critérios de aceite aprovados estão atendidos; há
  evidência de testes passando; a documentação está consistente; não há bloqueio oculto; e a
  revisão humana foi concluída. `/speckit-converge` é apoio à verificação e MUST NOT substituir a
  aprovação.

**Racional:** o processo é parte do entregável; término sem evidência e aprovação não é término.

## Stack e Restrições Técnicas

- Stack aprovada: PHP 8.5, Laravel 13, PostgreSQL (mesma versão principal em desenvolvimento,
  testes e CI, fixada explicitamente no plano), Laravel Sanctum, Pest 5 com plugin Laravel,
  Laravel Pint, Docker Compose via Laravel Sail, L5-Swagger (OpenAPI/Swagger UI) e GitHub Actions.
- As versões MUST ser reproduzíveis por meio do `composer.lock`. Imagens de container MUST ter
  tag fixada, sem `latest`.
- A aplicação MUST NOT incluir frontend próprio, starter kit de UI, Redis ou outros serviços sem
  necessidade aprovada.
- Estão fora do escopo (e MUST NOT ser implementados): pagamentos, recorrência, lista de espera,
  notificações por e-mail, integrações externas, aplicativo mobile, multiempresa, cadastro de
  participantes, exclusão definitiva de espaços e reservas, edição ou reagendamento de reserva,
  transferência de responsável, cadastro público de administrador, recuperação ou verificação de
  senha, feriados e horários especiais, refresh tokens e relatórios analíticos.

## Fluxo de Trabalho e Portões de Qualidade

- Ordem das etapas do Spec Kit: constituição → especificação (com clarificações, se necessárias)
  → plano → tarefas → implementação por grupos → convergência. Cada etapa MUST terminar com um
  checkpoint de aprovação humana antes da seguinte.
- A implementação MUST ocorrer por grupos de tarefas aprovados. O agente MUST informar os IDs
  tratados antes de editar e MUST marcar como concluído somente o que foi verificado.
- Comandos destrutivos (`migrate:fresh`, `docker compose down -v`, `git reset --hard` ou
  equivalentes) MUST NOT ser executados sem confirmação do alvo e aprovação da perda de dados.
- O scaffold Laravel MUST ser criado sem sobrescrever documentação, `.specify/`, `.claude/` ou
  `.git/`.
- Segredos, tokens e dados pessoais MUST ficar fora do Git. O projeto MUST NOT ser publicado nem
  atribuído a terceiros sem autorização.

## Governance

Esta constituição prevalece sobre outras práticas do projeto. Plano, tarefas e implementação MUST
ser verificados contra ela, e qualquer desvio MUST ser justificado por escrito e aprovado antes
de seguir.

- **Emendas:** MUST ser propostas por escrito, aprovadas por Laiendes Santana e refletidas nos
  artefatos derivados (especificação, plano e tarefas), com plano de migração quando houver
  impacto. A fonte `docs/sdd/CONSTITUTION.md` MUST ser alterada primeiro, e esta constituição
  regenerada a partir dela.
- **Versionamento (semântico):** MAJOR para remoção ou redefinição incompatível de princípios;
  MINOR para novo princípio ou seção, ou ampliação material de orientação; PATCH para
  esclarecimentos e ajustes de redação.
- **Revisão de conformidade:** cada checkpoint de etapa e cada grupo de tarefas MUST incluir a
  verificação dos princípios I a VI. `/speckit-converge` e `/speckit-analyze` apoiam a verificação,
  mas a aprovação final é humana.
- Orientação operacional: `README.md` e `docs/sdd/SDD_GUIDE.md`.

**Version**: 1.0.0 | **Ratified**: 2026-12-17 | **Last Amended**: 2026-12-17
