# ReservaFácil — Guia Spec First com Claude Code no VS Code

**Responsável:** Laiendes Santana | **Objetivo:** conduzir o MVP por especificações, sem entregar código pronto ao agente antes do planejamento.

## 1. Entenda o combinado

ChatGPT preparou as fontes iniciais de documentação. Claude Code vai criar a aplicação no VS Code, a partir delas. Você revisa e aprova. O Spec Kit gera artefatos próprios e não deve ser tratado apenas como um nome para um prompt de programação.

- **Fontes:** README, CONSTITUTION.md e SPECIFICATION.md. Não substituir os arquivos originais silenciosamente.
- **Artefatos gerados:** constituição oficial do Spec Kit, especificação da feature, plano, tarefas e evidências do fluxo. O Spec Kit gerencia seus caminhos e templates; não inventar caminhos ou criar duplicatas do artefato ativo.
- **Idéia de Spec First:** a especificação conduz a primeira entrega. A preservação da documentação e dos commits para a apresentação é desejável, mas não significa que o projeto já seja Spec Anchored ou Spec as Source.

## 2. Instalar Claude Code e preparar VS Code

No Windows, abra Ubuntu via WSL2. Confira Docker, Python 3.11+, Git e curl conforme o [README](../../README.md). Evite instalar CLAUDE no Windows e depois tentar usar esse binário dentro do WSL.

No terminal WSL:

```bash
# Se Claude Code ainda não estiver instalado, use o instalador oficial.
# Leia o script/documentação e execute apenas se confiar na origem.
curl -fsSL https://claude.ai/install.sh | bash
```

Reabra o terminal; verifique:

```bash
claude --version
```

Execute `claude` quando precisar iniciar/login. Autentique uma conta Anthropic com acesso ao Claude Code (ou a forma de faturamento/API autorizada). A assinatura ChatGPT não fornece acesso ao Claude Code. Não cole chaves no repositório ou chat. A CLI pode ser usada no terminal integrado mesmo sem extensão.

No VS Code:

1. Instale a extensão **WSL** da Microsoft (`ms-vscode-remote.remote-wsl`).
2. Instale **Claude Code**, publicada pela Anthropic, pela busca de extensões (`Ctrl+Shift+X`). Instale também no host remoto WSL se solicitado.
3. Na pasta do projeto, execute `code .` no WSL; confirme o indicador WSL no canto inferior esquerdo e abra o terminal integrado Bash.
4. Abra a paleta de comandos (`Ctrl+Shift+P`), busque Claude Code e abra a visualização do agente. Se a interface gráfica não mostrar as skills, use `claude` no terminal integrado do mesmo workspace; ambos trabalham no mesmo repositório.
5. Mantenha permissões normais e revisão das alterações. Não habilite modo que contorne permissões. Não dê acesso a arquivos privados da empresa ou outros projetos.

## 3. Instalar e inicializar o GitHub Spec Kit

### 3.1. Ferramentas (terminal WSL)

```bash
python3 --version
uv --version
```

Se uv estiver ausente:

```bash
curl -LsSf https://astral.sh/uv/install.sh | sh
```

Reabra o terminal. Em seguida:

```bash
uv tool install specify-cli
specify version
specify check
specify init --help
```

A publicação oficial no PyPI é suportada pelo Spec Kit. Para maior reprodutibilidade, registre a versão mostrada por `specify version` (pode reinstalar de forma explícita com `uv tool install specify-cli==VERSAO`, usando o número real verificado). Se houver instalação antiga, consulte a seção de atualização da documentação oficial antes de substituir. Não misture uv e pipx para o mesmo executável. `specify check` pode listar agentes não instalados; apenas os requisitos para Claude precisam estar resolvidos. Não ignore falha da ferramenta escolhida.

### 3.2. Inicializar um novo projeto

Em WSL, escolha a pasta onde guarda projetos; mantenha no sistema de arquivos Linux para desempenho. Não usar diretório de outro projeto.

```bash
mkdir -p ~/projetos
cd ~/projetos
specify init reserva-facil --integration claude --script sh --integration-options="--no-model-invocation"
cd reserva-facil
```

A opção de integração instala as skills centrais para o Claude Code; a opção `--no-model-invocation` torna as skills centrais acionáveis pelo usuário, reforçando os checkpoints. É uma escolha para esta demonstração sem extensões adicionais. Caso a versão instalada não suporte essa opção, verifique `specify init --help` e a documentação Claude antes de usar o comando sem a opção; mantenha checkpoints manuais.

Se a pasta já existir, não execute o comando novamente às cegas. Para um projeto existente, revise e preserve uma base Git antes de `specify init --here --integration claude --script sh`; se a ferramenta pedir merge, revise os caminhos conflitantes. Não usar `--force` sem revisar a base. Neste guia preferimos começar do diretório novo e vazio.

Copie os quatro Markdown entregues respeitando a estrutura abaixo (se baixou ZIP, extraia primeiro; não sobrescreva arquivos da ferramenta):

```text
reserva-facil/
├── README.md
├── docs/
│   └── sdd/
│       ├── CONSTITUTION.md
│       ├── SPECIFICATION.md
│       └── SDD_GUIDE.md
├── .specify/                # gerado pelo Spec Kit
└── .claude/                 # gerado para Claude Code
```

A instalação recente do Spec Kit usa skills em `.claude/skills/`; confirme os nomes presentes e o caminho exato na saída da instalação:

```bash
ls -la
ls .specify
ls .claude/skills
find .claude/skills -name SKILL.md
```

O Git no Spec Kit atual pode ser gerenciado por extensão opcional; para este MVP, use Git manualmente (sem dependência extra). Se ainda não existir repositório:

```bash
git init -b main
```

Crie/revise `.gitignore` antes do primeiro commit: ignore `.env`, `.env.*` com exceção de exemplos sem segredos, `vendor/`, `node_modules/`, configurações locais/segredos de agente, logs de execução privados. Preserve as skills e os artefatos versionáveis. Não ignorar toda a pasta `.specify` nem `.claude/skills`. Depois de revisar:

```bash
git status --short
git add README.md docs/sdd .specify .claude .gitignore
git --no-pager diff --cached --stat
git --no-pager diff --cached
git commit -m "docs: adiciona documentação inicial e configura Spec Kit"
git switch -c feature/reserva-facil-mvp
code .
```

Ajuste a lista de arquivos ao que realmente foi gerado; não adicionar segredos. Se o Git solicitar identidade, configure nome e e-mail profissional apropriados. Sem ligação remota ou push até autorização. O diretório da feature ativa será definido pelo Spec Kit na etapa de especificação, não se baseie exclusivamente no nome da branch.

### 3.3. Primeiro prompt ao Claude (chat, sem slash)

Cole este texto antes de começar o fluxo:

> Você implementará a API REST ReservaFácil somente depois da aprovação de constituição, especificação, plano e tarefas. Leia integralmente README.md, docs/sdd/CONSTITUTION.md, docs/sdd/SPECIFICATION.md e docs/sdd/SDD_GUIDE.md. Estes são documentos de entrada, não artefatos gerados. Resuma o propósito, escopo, decisões em aberto e restrições. Não escreva código, não instale dependências da aplicação, não execute migrations e não avance sozinho. Aguarde minhas instruções para cada skill. Use Laravel 13, PHP 8.5, PostgreSQL, Sanctum, Pest e Swagger; respeite SRP estrito, Repositories exclusivos para acesso a dados e critérios aprovados. Se uma regra for ambígua, pergunte; não invente. Não escreva arquivos fora deste workspace sem autorização, exceto quando eu aprovar o scaffold temporário descrito no README.

Abra/reinicie a sessão Claude se iniciou antes do Spec Kit; verifique os comandos sugeridos ao digitar `/speckit`. No Claude Code, os comandos atuais são **com hífen**. Eles são skills do chat, não comandos Bash. Outras integrações podem usar nomes diferentes. Se uma skill não aparecer, verifique a instalação e a versão; não simule com um prompt solto e alegue que o Spec Kit executou.

## 4. Constituição — comando 1 (chat Claude)

```text
/speckit-constitution Leia docs/sdd/CONSTITUTION.md e README.md. Gere a constituição oficial do Spec Kit preservando todos os princípios obrigatórios, incluindo SRP, Controller-Service-Repository, Form Requests, API Resources, Pest com descrições em português, acesso a dados exclusivamente nos Repositories, PostgreSQL em testes, proteção da concorrência e controle de escopo. Não desenvolva código, não crie o plano, reporte os arquivos gerados e pare para minha revisão.
```

**Checkpoint:** conferir a constituição gerada (normalmente `.specify/memory/constitution.md`, confirme na saída). Ela preserva as regras? Alguma menos rigorosa? Se divergente, solicite correção da constituição; não avance. Versione o artefato após aprovação.

## 5. Especificação — comando 2 (chat Claude)

Trataremos o pequeno MVP como uma feature delimitada para esta demonstração; subdividir as tarefas em histórias, não em nove projetos separados. Se o Spec Kit gerar diretório de feature, preserve o identificador e o arquivo ativo que ele informar.

```text
/speckit-specify Crie a especificação funcional do MVP ReservaFácil com base em docs/sdd/SPECIFICATION.md e na constituição aprovada. Preserve US-01 a US-09, os IDs de critérios CA, regras RN, permissões, casos de borda de intervalos, concorrência e fora do escopo. Não introduza decisões técnicas, tabelas físicas, código, frameworks ou novas funcionalidades no spec.md. Preserve o mapeamento aos critérios originais. Identifique explicitamente as decisões da seção 10 que preciso validar, use perguntas para ambiguidades reais e pare após gerar o artefato. Não execute plan ou implement.
```

**Checkpoint:** confirme o arquivo `spec.md` e eventuais checklists produzidos. Revise as decisões de detalhamento da seção 10. Exemplo: um usuário pode reservar 11h–12h se já houver reserva 10h–11h? Sim. Duas solicitações simultâneas conflitantes? No máximo uma confirma. Cancelamento só pelo titular antes do início? Confirme. Não deixar o agente escolher regras diferentes.

Se houver dúvida, ajuste primeiro SPECIFICATION.md com a resposta aprovada e faça refletir no spec ativo. Skill opcional `/speckit-clarify` pode apoiar essa revisão; não a use para produzir código. Exemplo:

```text
/speckit-clarify Revise apenas as ambiguidades que afetam os critérios do ReservaFácil. Traga cada questão para eu decidir; não introduza requisitos nem altere regras aprovadas sem confirmação.
```

Avance somente quando as dúvidas relevantes estiverem resolvidas. Não exigir tecnologia dentro do spec funcional.

## 6. Plano técnico — comando 3 (chat Claude)

```text
/speckit-plan Use Laravel 13 (compatível com o plugin Pest 5), PHP 8.5, PostgreSQL, Docker Compose/Sail, Sanctum com token Bearer, Pest, Pint, L5-Swagger/OpenAPI e GitHub Actions. Leia README.md, constituição gerada e spec.md aprovado. Planeje o scaffold sem sobrescrever os documentos ou skills; proponha entidades, restrições e modelo de dados, endpoints e contratos REST, status HTTP, autorização, isolamento de banco de testes, fuso e serialização de datas. Justifique a estratégia atômica de prevenção de conflito entre reservas e mudanças de estado/horário do espaço; inclua teste concorrente real com conexões/processos separados. Inclua procedimento seguro para conta admin de demo, documentação Swagger e CI. Não implemente nem instale pacotes ainda. Registre decisões e pare.
```

**Checkpoint:** revise `plan.md` e artefatos auxiliares (por exemplo, research, data-model, contracts ou quickstart se gerados). Não presumir que todos existem. Perguntas mínimas:

- A estrutura mantém Services sem queries e Controllers finos?
- A estratégia de integridade impede conflito sob concorrência (não apenas validação sequencial)? Mudanças concorrentes de estado/horário foram consideradas?
- Há separação de banco de teste e ambiente de demo?
- Os endpoints e respostas cobrem somente critérios aprovados?
- O plano permite usar a interface Swagger com autenticação Bearer, e a CI testa PostgreSQL?
- As escolhas de versões, comandos, dependências e criação do scaffold foram revisadas?

Não impor uma técnica de lock ou migration sem revisão. Se o plano diverge de comportamento aprovado, corrigir plano ou voltar ao spec se o requisito mudou — nunca contornar a regra silenciosamente.

## 7. Tarefas — comando 4 (chat Claude)

```text
/speckit-tasks Gere tasks.md do MVP a partir do plano, da especificação e da constituição aprovados. Divida em tarefas pequenas e dependências explícitas, incluindo scaffold e instalação dos pacotes, banco isolado, autenticação, espaços, disponibilidade, reservas, cancelamento, listagens, testes Pest por critério (incluindo concorrência real), Swagger, CI e README final. Preserve o mapeamento para IDs de histórias e critérios. Não acrescente tarefas fora do escopo nem execute implementação. Pare para revisão.
```

**Checkpoint:** todos os critérios possuem cobertura? Os testes concorrentes estão previstos? As tarefas têm caminho e sequência verificável? Nenhum módulo extra? Rever tamanho e dependências. Poderá usar opcionalmente `/speckit-analyze` (análise de consistência sem implementação) se estiver disponível, e revisar os achados antes de avançar. Para a apresentação, o caminho curto de seis comandos é suficiente desde que as revisões sejam feitas.

## 8. Implementação — comando 5 (chat Claude)

Somente depois de aprovar `tasks.md`.

```text
/speckit-implement Execute apenas o primeiro grupo de tarefas aprovado, começando pela infraestrutura e scaffold se ainda necessários. Siga o README para instalação em WSL/Sail, preserve os documentos e não use comandos destrutivos. Em cada grupo, respeite constituição e critérios de aceite, crie/teste apenas o necessário, relate comandos, arquivos, resultados de testes e tarefas concluídas. Marque como concluído somente o que foi realmente verificado. Pare ao final do grupo e aguarde minha aprovação; não execute converge nem publique sozinho.
```

Ao autorizar o próximo grupo, invoque novamente a skill:

```text
/speckit-implement Execute apenas o próximo grupo pendente que acabei de aprovar. Informe os IDs que serão tratados antes de editar; não avance além deles. Ao terminar, apresente o diff resumido, testes executados, resultados e tarefas atualizadas. Pare.
```

O escopo de cada rodada é controlado pela instrução e pelo checkpoint humano; inspecione a prévia da skill e interrompa se o agente extrapolar. O modo de operação do Claude pode variar por release; você continua podendo rejeitar alterações/comandos.

**Verificação após cada grupo (terminal):**

```bash
git status --short
git --no-pager diff --stat
git --no-pager diff
# Com Sail ativo:
./vendor/bin/sail artisan test
./vendor/bin/sail pint --test
```

Use o conjunto de testes relevante durante desenvolvimento e a suíte completa ao concluir. Não avance com erros ocultados. Não usar banco dev para testes. Se houver dependência incompatível, preserve o framework escolhido e revise antes de instalar alternativa. Não execute `docker compose down -v`, `git reset --hard`, `migrate:fresh` ou equivalentes sem saber exatamente o alvo e aprovar a perda de dados.

## 9. Convergência — comando 6 (chat Claude)

Com tarefas implementadas e evidências disponíveis:

```text
/speckit-converge Compare a implementação com a constituição, spec.md, plan.md e tasks.md. Faça uma matriz de conformidade por história e critério CA da documentação de origem, verificando permissões, status, integridade das reservas, disponibilidade, cancelamento, teste concorrente real e Swagger. Diferencie verificado por teste, verificação manual, incompleto e não executado. Se houver lacuna, registre apenas a tarefa necessária dentro do escopo; não implemente nem altere regras. Apresente o resultado e pare para minha decisão.
```

Convergência pode acrescentar tarefas pendentes. Se aprovado, retorne a `/speckit-implement` para as lacunas e depois a `/speckit-converge`. Repita até não existir lacuna do escopo. O resultado do agente ainda precisa da sua conferência.

### Checklist final

- [ ] Todos os critérios CA da especificação mapeados e verificados.
- [ ] PostgreSQL funciona e teste de concorrência realmente exercitado com transações independentes.
- [ ] Todos os testes passam e Pint --test passa.
- [ ] Swagger gerado e aberto; login, autorização e respostas corretos.
- [ ] CI configurada e execução verificada quando disponível.
- [ ] README atualizado para os comandos reais, pré-requisitos e conta admin da demo.
- [ ] Segredos, tokens, dados pessoais e dependências locais ausentes do Git.
- [ ] Branch, diffs e commits revisados; publicação somente após autorização.

## 10. Como demonstrar na apresentação

Sugestão de sequência curta, usando Swagger UI após conclusão:

1. Mostre a constituição, o spec gerado, o plano e a lista de tarefas, destacando um ID de critério e a regra de concorrência.
2. Autentique admin de demonstração e cadastre a sala com abertura 08h e fechamento 18h.
3. Cadastre/login dois usuários comuns com dados fictícios. Escolha uma data futura real no fuso local.
4. Usuário A reserva das 10h às 11h. Mostre resposta 201.
5. Usuário B tenta 10h30–11h30 → conflito 409. Em seguida tenta 11h–12h → reserva válida. Intervalos adjacentes demonstram uma decisão explícita.
6. Usuário A cancela a própria reserva futura; usuário B consulta e vê 10h–11h livre.
7. Exiba o teste de concorrência real e o resultado de testes. A tentativa via Swagger em sequência não é teste simultâneo.
8. Mostre a matriz de convergência e o critério que foi rastreado do documento ao teste.

Para cada etapa SDD, preserve os artefatos no Git e tire capturas apenas de dados fictícios, sem tokens completos, chaves, dados de clientes ou credenciais. Aponte que as especificações precederam a geração de código. Se usar o exemplo para um slide, mantenha WRTecnologia apenas como contexto da apresentação, não como proprietária do projeto.

## 11. Referências oficiais e diagnóstico

- Spec Kit instalação: https://github.github.com/spec-kit/installation.html
- Spec Kit integração Claude: https://github.github.com/spec-kit/integrations/claude.html
- Skill invocation / processo: https://github.github.com/spec-kit/quickstart
- Comandos centrais CLI: https://github.github.com/spec-kit/overview/core.html
- Claude Code no VS Code: https://code.claude.com/docs/en/vs-code
- Claude Code instalação: https://code.claude.com/docs/en/overview
- uv: https://docs.astral.sh/uv/getting-started/installation/

Se a CLI reportar comandos inexistentes, registre a saída de `specify version` e `specify init --help`, confirme a integração e a versão na documentação. Não combine a sintaxe antiga `--ai` ou comandos genéricos antigos com esta versão. Se houver problema na extensão, confirme que a pasta aberta é a do WSL e reinicie a sessão Claude. Para dúvidas de instalação do Laravel, retorne ao README e use as fontes oficiais da versão 13.

Documentação preparada, não executada. As ações de instalação, geração de artefatos, teste e publicação permanecem sob controle de Laiendes no VS Code.
