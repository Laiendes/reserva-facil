# ReservaFácil — Constituição do projeto

**Versão inicial:** 1.0 · **Responsável pela aprovação:** Laiendes Santana  
**Uso:** entrada para `/speckit-constitution`. Este arquivo é a proposta de princípios aprovada para o MVP; o artefato de constituição gerado pelo Spec Kit deve preservá-los. Não contém implementação.

## I. Escopo e revisão humana (inegociável)

- O escopo é a API REST ReservaFácil, definido em [SPECIFICATION.md](SPECIFICATION.md). Não produzir frontend próprio, novas funcionalidades, dependências extras ou refatorações fora do escopo.
- Antes de código de negócio, produzir e revisar constituição, especificação, plano técnico e tarefas, nessa ordem. Parar depois de cada etapa; somente Laiendes autoriza o avanço.
- Não transformar dúvidas em requisitos inventados. Apresentar a dúvida, impacto e alternativas; aguardar decisão. Quando o requisito mudar antes da entrega, alterar o documento primeiro e refletir a mudança nos artefatos derivados.
- O plano deve deixar claro o que será construído. As tarefas devem ser pequenas, rastreáveis aos critérios de aceite, ordenadas por dependências e verificáveis. Nenhum commit, push ou ação destrutiva automática sem autorização.

## II. Responsabilidade única e arquitetura (inegociável)

Fluxo: `Route → Middleware (quando aplicável) → Form Request → Controller → Service → Repository → PostgreSQL`. A resposta passa pelo API Resource.

- **Controllers:** somente orquestram a requisição validada, chamam Services e retornam Resources/respostas apropriadas. Sem regras de negócio, consultas ou persistência.
- **Form Requests:** validação de formato, campos obrigatórios e autorização aplicável. Regras de existência/unicidade que exigem acesso a dados devem usar os Repositories ou mecanismos de validação orientados por eles, não queries ad hoc. Conflito de reserva é regra de negócio, não mera validação de formulário.
- **Services:** concentram regras de negócio, autorização de domínio quando necessária e coordenação de operações. Nunca constroem queries Eloquent/Query Builder, fazem persistência direta, carregam relações por consulta ou manipulam conexão SQL. Solicitar ao Repository os dados e a operação atômica necessários.
- **Repositories:** únicos responsáveis por leituras e escritas de dados de negócio, consultas, carregamento de relações, persistência e operações transacionais/locks necessários. Framework, migrations, fixtures e factories não são Services/Controllers e têm responsabilidades próprias.
- **Models:** relações, casts e invariantes locais simples; sem orquestrar serviços, consultas de negócio ou persistências implícitas dispersas.
- **API Resources:** serialização consistente, não expor modelos Eloquent diretamente, não disparar consultas na serialização; carregar relações no Repository. Respostas sem corpo (204, por exemplo) e erros do framework são exceções naturais.
- **Policies/Middleware:** autorização por identidade e perfil. Consultas de negócio, se necessárias, devem passar pelo Repository.
- Preferir componentes concretos e simples; não criar abstrações desnecessárias. Injetar dependências sem instanciar Services/Repositories manualmente nos Controllers.

## III. Integridade das reservas e segurança (inegociável)

- A restrição de não sobreposição deve permanecer verdadeira mesmo com pedidos simultâneos, inclusive em processos ou instâncias diferentes.
- Não basta consultar disponibilidade e depois gravar sem proteção atômica. O plano deve explicar a estratégia PostgreSQL (por exemplo, lock transacional do espaço com revalidação, ou restrição de exclusão apropriada) e o tratamento de conflito. A escolha será revisada pelo responsável, não imposta por este documento.
- Escritas que modificam o estado relevante do espaço e das reservas devem participar da mesma garantia de consistência, quando necessário.
- Autenticação por Bearer token Sanctum; não aceitar identidade/perfil enviados pelo cliente como fonte de autorização. Registro público cria apenas usuário comum. Administrador provisionado por mecanismo local seguro; nunca por cadastro público.
- Senhas com hash do framework; nunca expor senha, hash, token armazenado, credenciais ou outros segredos. Login limitado contra tentativas abusivas; logout revoga o token da sessão corrente. Não incluir refresh token, e-mail de confirmação ou recuperação de senha no MVP.
- Dados, datas e permissões validados no servidor. O código deve evitar vazamento de informações pessoais na consulta de disponibilidade.

## IV. Convenções do código e contratos

- PHP 8.5, Laravel 13, PostgreSQL também nos testes de integração, Sanctum, Pest, Pint, Docker Compose/Sail, GitHub Actions e OpenAPI/Swagger UI, conforme [README](../../README.md). Manter versões reproduzíveis com `composer.lock`.
- Classes, métodos, campos e variáveis em inglês; Enums com sufixo `Enum` (arquivo e classe). Testes e descrições em português. Código e documentação técnica podem usar identificadores estáveis em inglês.
- REST JSON. Status esperados: 200 consultas/edições, 201 criação, 204 logout sem corpo, 401 ausência/invalidade de credencial, 403 acesso por perfil/proprietário proibido, 404 recurso inexistente, 409 conflito de estado/reserva, 422 dados de entrada inválidos. Credenciais inválidas em login: 401 com mensagem genérica; excesso de tentativas: 429. O plano define formato consistente de erro e o documenta.
- Não retornar sucesso se a operação falhar. Não retornar stack trace nem informação sensível. Listagens de reservas paginadas; contrato e parâmetros documentados.
- Política temporal: regras de calendário em America/Fortaleza, horários com offset explícito na entrada e armazenamento de instantes consistente. Ver SPECIFICATION.md para os limites funcionais.

## V. Testes e qualidade (inegociável)

- Testes Pest cobrindo exclusivamente os critérios de aceite e regras aprovados, com descrições em português. Usar testes Feature para endpoints e Unit quando regras isoladas justificarem. Casos de concorrência devem usar PostgreSQL real com conexões/processos independentes e dados previamente confirmados, não uma sequência de chamadas que apenas imita concorrência.
- Isolar banco de testes do banco de desenvolvimento, inclusive na CI; garantir que migrations e fixtures de teste não possam apagar dados de demonstração. Não recorrer a SQLite para validar comportamento específico de PostgreSQL.
- Para cada tarefa, implementar testes associados e executar o grupo relevante; ao finalizar a entrega, executar suíte completa, Pint em modo verificação e gerar documentação Swagger.
- Todo endpoint aprovado deve ter exemplos e respostas esperadas na OpenAPI; exponha interface de documentação apenas em ambientes autorizados.
- A CI deve executar Composer a partir do lockfile, instalar PHP 8.5 e dependências necessárias, aguardar PostgreSQL e executar testes e Pint. Falhas impedem conclusão; não contornar testes, não alterar critérios para encaixar código.
- Não usar dependências que não tenham sido aprovadas, não desabilitar requisitos de plataforma, nem registrar credenciais no Git.

## VI. Governança Spec First e término

A especificação conduz a implementação inicial. Os documentos e commits desta demonstração serão preservados para evidenciar o processo; isso não obriga que, depois de encerrado o MVP, todo ajuste futuro siga Spec Anchored. Não confundir nível de adoção com ferramenta.

Uma entrega só está pronta quando os critérios de aceite aprovados estão atendidos, há evidência de testes passando, documentação consistente, nenhum bloqueio oculto e a revisão humana foi concluída. `/speckit-converge` é apoio à verificação, não substitui a aprovação.
