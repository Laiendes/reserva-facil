# ReservaFácil

API REST para gestão de espaços compartilhados e reservas, desenvolvida por **Laiendes Santana** como projeto de portfólio e demonstração de **Spec Driven Development — Spec First**.

## Objetivo

Permitir que pessoas encontrem horários disponíveis, reservem e cancelem suas próprias reservas; administrar espaços e consultar agendamentos, garantindo que o mesmo espaço não tenha reservas confirmadas sobrepostas, inclusive sob concorrência.

## Estado do projeto

Documentação inicial pronta para revisão e uso com Claude Code. A aplicação ainda não foi implementada, os pacotes não foram instalados e nenhum teste foi executado. Os comandos deste README são instruções para o desenvolvimento local; não são evidência de execução.

## Documentos

| Arquivo | Finalidade |
|---|---|
| [docs/sdd/SPECIFICATION.md](docs/sdd/SPECIFICATION.md) | Requisitos, regras, histórias, critérios de aceite, casos de borda e fora de escopo |
| [docs/sdd/CONSTITUTION.md](docs/sdd/CONSTITUTION.md) | Princípios e convenções obrigatórias |
| [docs/sdd/SDD_GUIDE.md](docs/sdd/SDD_GUIDE.md) | Passo a passo e prompts para o Claude no VS Code |

Leia o guia SDD antes de iniciar código. O plano técnico e as tarefas serão gerados pelo Spec Kit, revisados por Laiendes e não estão antecipados nesta entrega.

## Stack aprovada

| Componente | Escolha |
|---|---|
| Linguagem / framework | PHP 8.5 / Laravel 13 (última versão compatível da série 13) |
| Banco | PostgreSQL (mesma versão principal no desenvolvimento, testes e CI; planejar e fixar explicitamente, proposta 17) |
| Autenticação | Laravel Sanctum — tokens Bearer |
| Testes | Pest 5 + plugin Laravel 5, compatíveis com Laravel >= 13.23 |
| Formatação | Laravel Pint |
| Ambiente | Docker Compose por meio do Laravel Sail (PHP 8.5 + PostgreSQL) |
| Documentação interativa | L5-Swagger 12.x, OpenAPI/Swagger UI |
| CI | GitHub Actions |
| SDD / implementação | GitHub Spec Kit (Specify CLI) / Claude Code no VS Code |

Escolhas técnicas detalhadas como esquema, controle de concorrência, endpoints e autorização serão registradas no plano. A meta é uma aplicação pequena, sem frontend próprio; não instalar React, starter kit de UI, Redis ou outros serviços sem necessidade aprovada.

## 1. Preparar o ambiente — Windows 10/11 + WSL Ubuntu

Você já utiliza WSL Ubuntu e Docker Desktop. Preferir este caminho, para evitar misturar dependências PHP do Laragon com o ambiente do projeto. **Execute os comandos Bash abaixo no Ubuntu/WSL, não no PowerShell nem no Git Bash do Laragon.** O VS Code continuará sendo o editor no Windows, conectado ao WSL.

Pré-requisitos:

- WSL2 com Ubuntu (24.04 atende), Git, curl, Python 3.11+; o Python 3.12 já instalado atende.
- Docker Desktop iniciado, usando WSL2 e com integração habilitada para Ubuntu em Settings → Resources → WSL Integration.
- VS Code e extensão WSL instalada. Claude Code e Spec Kit serão configurados conforme o guia SDD.
- PHP 8.5 e Composer 2 no WSL para criar a base Laravel e instalar Sail. Depois disso, executar Composer/PHP/Artisan pelo Sail.

Verificar:

```bash
git --version
curl --version
python3 --version
docker --version
docker compose version
docker info
php -v
composer --version
```

Se Git/curl estiverem ausentes:

```bash
sudo apt update
sudo apt install git curl unzip
```

Se PHP 8.5 ou Composer estiverem ausentes no WSL, utilizar o instalador Linux recomendado pelo Laravel (leia o script/documentação e execute apenas se confiar na origem):

```bash
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

Reabra o terminal e confira `php -v` e `composer --version`. Se precisar, verifique extensões com `php -m`; não use `--ignore-platform-reqs`. Esse PHP do WSL não exige substituir o PHP do Laragon no Windows.

## 2. Preparar o repositório e as ferramentas primeiro

Siga as seções 1–3 do [guia SDD](docs/sdd/SDD_GUIDE.md) **antes** de gerar código da aplicação. Ele explica a preparação de um repositório apenas documental, instalação do Spec Kit, integração Claude e revisão dos artefatos.

A sequência de instalação a seguir deve ser usada pelo Claude **somente na fase de implementação aprovada**. O esqueleto Laravel será criado sem sobrescrever a documentação, as skills ou o Git. Não execute `composer create-project` diretamente em pasta não vazia.

## 3. Scaffold Laravel e dependências (depois de aprovar o plano e as tarefas)

Exemplo de procedimento a partir da raiz de um repositório que já contém documentação e Spec Kit. O Claude deve inspecionar os arquivos e propor as cópias sem colisões; não deve apagar ou sobrescrever arquivos rastreados.

1. Criar um esqueleto Laravel em pasta temporária fora do repositório:

```bash
# Na raiz do repo reserva-facil
repo="$(pwd)"
tmp="$(mktemp -d)"
composer create-project 'laravel/laravel:^13.0' "$tmp/laravel" --no-interaction
```

2. Inspecionar os arquivos na pasta temporária e copiar somente o esqueleto necessário para o repositório. Preservar README, `docs/sdd/`, `.specify/`, `.claude/` e `.git/`. Se houver colisão de configuração, comparar e mesclar conscientemente. Não copiar `vendor/`, `.git/`, `.env`, arquivo de banco SQLite gerado pelo template nem sobrescrever o README. Revisar a lista antes de aceitar a cópia. Um exemplo de prévia com rsync (instale rsync com `sudo apt install rsync` se necessário):

```bash
rsync -avhn --ignore-existing \
  --exclude='.git/' --exclude='.env' --exclude='vendor/' \
  --exclude='README.md' --exclude='database/database.sqlite' \
  "$tmp/laravel/" "$repo/"
```

Após revisar, remover **somente** a opção `n` de simulação (trocar `-avhn` por `-avh`) e repetir. Inspecionar colisões, em particular `.gitignore`, para manter segredos e dependências fora do Git. Manter a pasta temporária até confirmar que a base está íntegra.

3. Criar o ambiente local e instalar Sail (PHP 8.5 do WSL):

```bash
cd "$repo"
composer install
# Somente se .env não existir:
test -f .env || cp .env.example .env
# Em projeto novo sem APP_KEY:
php artisan key:generate
composer require laravel/sail --dev
php artisan sail:install
```

Selecione **pgsql** (PostgreSQL) quando solicitado. Não selecione serviços não utilizados. Confirme em `compose.yaml` que o runtime de Sail usa `vendor/laravel/sail/runtimes/8.5`, e que o PostgreSQL está na mesma versão principal definida no plano (fixe a tag da imagem; não use `latest`).

4. Ajustar o `.env` local de acordo com a configuração gerada pelo Sail. Exemplo (substitua a senha local de exemplo por uma sua e nunca a versione):

```dotenv
APP_NAME=ReservaFacil
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost
DB_CONNECTION=pgsql
DB_HOST=pgsql
DB_PORT=5432
DB_DATABASE=reserva_facil
DB_USERNAME=sail
DB_PASSWORD=SUBSTITUA_POR_SENHA_LOCAL
```

Manter alinhados o usuário/banco/senha com `compose.yaml`. Um volume PostgreSQL já inicializado não muda suas credenciais automaticamente quando o `.env` muda. Em caso de portas ocupadas, ajustar `APP_PORT` e `FORWARD_DB_PORT` (a porta interna do banco permanece 5432). Não apagar volumes sem autorização.

```bash
./vendor/bin/sail up -d
./vendor/bin/sail php -v
./vendor/bin/sail artisan --version
./vendor/bin/sail ps
```

Após o start, é possível que o PostgreSQL ainda esteja inicializando; aguardar serviço saudável antes de migrar.

### 3.1. Autenticação API — Sanctum

```bash
./vendor/bin/sail artisan install:api
```

O comando prepara a infraestrutura API e Sanctum. Ele pode oferecer migrations; conferir a configuração antes de aceitá-las. Os endpoints de negócio e o uso de tokens serão implementados posteriormente de acordo com as tarefas.

### 3.2. Testes — Pest

Se o scaffold ainda contém PHPUnit como dependência direta e não está configurado para Pest:

```bash
./vendor/bin/sail composer remove phpunit/phpunit --dev
./vendor/bin/sail composer require --dev 'pestphp/pest:^5.0' 'pestphp/pest-plugin-laravel:^5.0' --with-all-dependencies
./vendor/bin/sail pest --init
```

Use `composer show` para conferir se já está instalado; não repetir remoção/init desnecessariamente. Caso haja conflito, revisar a versão Laravel (o plugin 5 exige >= 13.23), não desabilitar verificação de plataforma. O Claude deve configurar a integração de testes Feature com Laravel e converter/remover apenas os testes de exemplo do scaffold que não pertencem ao MVP.

### 3.3. Formatação — Pint

Laravel normalmente inclui Pint no scaffold. Se ausente:

```bash
./vendor/bin/sail composer require laravel/pint --dev
```

```bash
./vendor/bin/sail pint --test
```

Para formatar durante desenvolvimento: `./vendor/bin/sail pint`.

### 3.4. Documentação — OpenAPI (Swagger UI)

```bash
./vendor/bin/sail composer require 'darkaonline/l5-swagger:^12.0'
./vendor/bin/sail artisan vendor:publish --provider="L5Swagger\L5SwaggerServiceProvider"
```

O Claude deverá incluir metadados OpenAPI, schemas, segurança Bearer, parâmetros, operações e respostas para os endpoints do MVP. Após incluir os metadados:

```bash
./vendor/bin/sail artisan l5-swagger:generate
```

A URL sugerida é **http://localhost/api/documentation** (ajustar se usar outra porta ou rota). Não gerar antes de existirem metadados OpenAPI válidos. Use documentação apenas em local/teste ou ambiente de acesso explicitamente autorizado; nunca inserir tokens reais ou senhas nos exemplos.

### 3.5. Banco e execução

Após configurar o banco e criar migrations nas tarefas aprovadas:

```bash
./vendor/bin/sail artisan migrate
./vendor/bin/sail artisan route:list --path=api
```

O plano deve prever a criação controlada de uma conta administradora de demonstração (por exemplo, seeder de uso local com valores informados no ambiente e senha com hash, nunca credencial pública no Git). Executar somente o comando específico documentado pelo Claude após implementá-lo.

## 4. Banco de testes isolado

O Claude deve provisionar `reserva_facil_test` em PostgreSQL e configurar `.env.testing` local (não versionado) ou variáveis seguras equivalentes. Configure o `phpunit.xml` para não forçar SQLite ou o banco de desenvolvimento.

Para criar o banco local **uma única vez**, depois de o serviço estar saudável (assumindo usuário de exemplo `sail`):

```bash
docker compose exec pgsql psql -U sail -d postgres -c 'CREATE DATABASE reserva_facil_test;'
```

Se já existir, não recriar. Confirmar host `pgsql`, nome isolado, usuário/senha e APP_ENV=testing. No teste de concorrência, usar dados confirmados e conexões/processos independentes. `RefreshDatabase` dentro de transação não é suficiente para um teste que precisa compartilhar fixtures.

Antes de rodar migrations destrutivas ou testes que recriam tabelas, confirmar o nome do banco efetivo. Nunca rodar `migrate:fresh` no banco de demonstração.

```bash
./vendor/bin/sail artisan test
./vendor/bin/sail pint --test
./vendor/bin/sail artisan l5-swagger:generate
```

## 5. Contrato REST inicial para revisão no plano

Os caminhos abaixo são uma proposta de organização técnica, não um contrato implementado. Claude deve mantê-los ou explicar alterações legítimas antes da aprovação do plano; não criar endpoints fora das nove histórias.

| Método e rota (proposta) | História | Resultado |
|---|---|---|
| POST /api/register | US-01 | 201 |
| POST /api/login | US-02 | 200 |
| GET /api/me | US-02 | 200 |
| POST /api/logout | US-02 | 204 |
| GET /api/spaces | US-04 | 200 |
| GET /api/spaces/{space} | US-04 | 200 |
| POST /api/spaces | US-03 | 201 |
| PATCH /api/spaces/{space} | US-03 (dados e status) | 200 |
| GET /api/spaces/{space}/availability?date=YYYY-MM-DD | US-05 | 200 |
| POST /api/reservations | US-06 | 201 |
| GET /api/reservations | US-07 | 200 |
| GET /api/reservations/{reservation} | US-07 | 200 |
| PATCH /api/reservations/{reservation}/cancel | US-08 | 200 |
| GET /api/admin/reservations | US-09 | 200 |

Campos sugeridos em inglês: `name`, `email`, `password`, `password_confirmation`, `description`, `capacity`, `opening_time`, `closing_time`, `is_active`, `space_id`, `starts_at`, `ends_at`, `status`. Exemplo de instante com offset: `2027-01-20T10:00:00-03:00` (na demo, escolha uma data realmente futura). O plano deve alinhar serialização temporal e filtros, paginação, nomes exatos e erros. Não reservar em nome de terceiros.

## 6. CI e portfólio

O Claude deverá criar um workflow dentro de `.github/workflows/` quando aprovado nas tarefas:

- rodar em pull requests e pushes da branch principal;
- usar checkout, PHP 8.5 + Composer, extensões PostgreSQL e serviço PostgreSQL saudável da versão selecionada;
- usar banco isolado de testes, preparar chave da aplicação, executar `composer install` com lockfile, suíte Pest e Pint;
- documentar e garantir setup reprodutível; usar ações de procedência conhecida, permissões mínimas e versões revisadas.

A aplicação deve ter seu próprio README, sem credenciais ou dados privados da WRTecnologia. Preserve os artefatos e commits de Spec First para fins didáticos. Não publicar nem atribuir o projeto à empresa sem autorização.

Para clonar o repositório **depois de publicado** e instalar o projeto pronto: clonar, entrar no diretório, executar `composer install` com PHP 8.5, criar `.env` a partir de `.env.example`, gerar chave, iniciar Sail, migrar, criar conta administrativa segundo instruções finais e executar testes. Não instalar pacotes individualmente de novo: respeitar `composer.lock`. Ajustar o README final conforme a implementação real.

## 7. Referências técnicas verificadas

- Laravel 13: https://laravel.com/docs/13.x/installation
- Laravel Sail: https://laravel.com/docs/13.x/sail
- Laravel Sanctum: https://laravel.com/docs/13.x/sanctum
- Laravel Pint: https://laravel.com/docs/13.x/pint
- Pest: https://pestphp.com/docs/installation
- Plugin Pest Laravel: https://packagist.org/packages/pestphp/pest-plugin-laravel
- L5-Swagger: https://packagist.org/packages/darkaonline/l5-swagger
- L5-Swagger configuração: https://github.com/DarkaOnLine/L5-Swagger/wiki/Configuration
- Spec Kit: https://github.github.com/spec-kit/quickstart
- Claude Code: https://code.claude.com/docs/en/overview

Os comandos foram conferidos em documentação oficial e metadados de pacotes, mas não foram executados no computador de Laiendes. Registrar versões efetivamente instaladas e revisar eventuais mudanças de CLI antes de prosseguir.
