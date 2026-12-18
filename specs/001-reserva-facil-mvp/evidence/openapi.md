# Evidência — Fase 15: OpenAPI e Swagger UI (T144–T154)

Gerada pelo L5-Swagger **12.0.1** já instalado (swagger-php 7.15.0, Swagger UI 5.36.0); nenhuma dependência foi instalada ou atualizada. Fonte de verdade: `specs/001-reserva-facil-mvp/contracts/openapi.yaml` (não alterado). Todos os exemplos são fictícios; nenhum token, senha ou credencial consta na documentação ou neste arquivo.

## 1. Arquivos

| Tarefa | Arquivo |
|--------|---------|
| T144 | `app/OpenApi/OpenApiSpec.php` (Info, Server, `bearerAuth`, tags, respostas e parâmetros reutilizáveis, `security` global) |
| T145 | `app/OpenApi/Schemas.php` (17 schemas) |
| — | `app/OpenApi/Exemplos.php` (constantes de exemplos fictícios; auxiliar não previsto em tasks.md, apenas dados de documentação) |
| T146 | `app/OpenApi/AuthOperations.php` |
| T147 | `app/OpenApi/SpaceOperations.php` |
| T148 | `app/OpenApi/AvailabilityOperations.php` |
| T149 | `app/OpenApi/ReservationOperations.php` |
| T150 | `app/OpenApi/AdminOperations.php` |
| T151 | `config/l5-swagger.php`, `.env.example` |
| T153 | `tests/Feature/Docs/CoberturaOpenApiTest.php` |
| — | `tests/Feature/Docs/ExposicaoDaDocumentacaoTest.php` (desligamento da UI, Constituição V) |

Nenhuma consulta, regra de negócio, Controller, Service, Repository ou Resource foi alterado: as classes de `app/OpenApi` só têm atributos e métodos vazios.

## 2. Configuração (T151)

- Varredura apenas de `app/OpenApi`; rota `/api/documentation` (UI), `/docs` (JSON) e `/docs/asset/{asset}`; `generate_always=false`; versão OpenAPI `3.0.3` (como o contrato).
- Os esquemas de exemplo publicados pelo pacote (`api_key`, `oauth2`, `passport`, `sanctum`) foram removidos de `securityDefinitions`: o único esquema é `bearerAuth` (HTTP Bearer), declarado por atributo.
- **UI desligada fora de `local`/`testing`:** variável `L5_SWAGGER_UI_ENABLED` (`true`/`false`; vazia ou ausente = padrão do ambiente). Desligada, o `config` anula as rotas `api`, `docs` e `oauth2_callback`, e o pacote não registra nenhuma (as URLs respondem 404). Verificado com `route:list`: `APP_ENV=production` → 0 rotas de documentação; `APP_ENV=local` → 4 rotas (`api/documentation`, `api/oauth2-callback`, `docs`, `docs/asset/{asset}`). Documentada em `.env.example`.
- Armadilha evitada: `L5_SWAGGER_UI_ENABLED=` com valor vazio no `.env.example` desligaria a UI em `local` (`env()` devolve `''`); por isso a linha está comentada e a configuração trata `''` como "padrão do ambiente" (testado).

## 3. Geração (T152)

```
sail artisan l5-swagger:generate   →  "Regenerating docs default"
storage/api-docs/api-docs.json     →  existe, JSON válido, OpenAPI 3.0.3
git check-ignore -v storage/api-docs/api-docs.json  →  .gitignore:37:/storage/api-docs/
```

O contrato versionado continua em `specs/001-reserva-facil-mvp/contracts/openapi.yaml`; `storage/api-docs/` não é versionado.

## 4. Contrato × rotas × documentação gerada (T153, T154)

| Operação | Rota registrada | Contrato | Documentação gerada | Segurança |
|---|---|---|---|---|
| POST /register | sim | sim | sim | pública |
| POST /login | sim | sim | sim | pública |
| GET /me | sim | sim | sim | Bearer |
| POST /logout | sim | sim | sim | Bearer |
| GET /spaces | sim | sim | sim | Bearer |
| POST /spaces | sim | sim | sim | Bearer (admin) |
| GET /spaces/{space} | sim | sim | sim | Bearer |
| PATCH /spaces/{space} | sim | sim | sim | Bearer (admin) |
| GET /spaces/{space}/availability | sim | sim | sim | Bearer |
| GET /reservations | sim | sim | sim | Bearer |
| POST /reservations | sim | sim | sim | Bearer |
| GET /reservations/{reservation} | sim | sim | sim | Bearer |
| PATCH /reservations/{reservation}/cancel | sim | sim | sim | Bearer |
| GET /admin/reservations | sim | sim | sim | Bearer (admin) |

Total **14 = 14 = 14**. As rotas auxiliares (`up`, `sanctum/csrf-cookie`, `storage/{path}`, `api/documentation`, `docs`, `docs/asset/{asset}`, `api/oauth2-callback`) ficam fora da contagem. Públicas: apenas `register` e `login` (`security: []`); as outras 12 herdam `bearerAuth` e documentam 401.

**Comparação ad hoc, não versionada** (script em Python fora do repositório, sensível a mutações: ao alterar `minimum`, remover um 401 e mudar a segurança do login, acusou as 3 divergências), com normalização que ignora apenas `description`, `summary`, `title`, `example(s)` e a posição dos parâmetros (no contrato estão no nível do caminho; na documentação, por operação): operações e métodos, parâmetros efetivos (nome, local, obrigatoriedade, tipo, limites, enum, default), segurança, tags, corpo de requisição, **códigos e conteúdo (schema) de cada resposta**, e os 4 grupos de `components` (17 schemas, 5 respostas, 4 parâmetros, 1 esquema de segurança), servidores e tags.

**Resultado: 0 divergências.** Diferenças cosméticas deliberadas e fora da comparação: a descrição de `info` (o contrato diz "Contrato proposto para revisão"), os exemplos adicionais (a documentação traz `example` no nível da mídia em todas as respostas de sucesso e `example` em propriedades; o contrato só em alguns pontos) e a posição dos parâmetros de caminho. Nenhum ajuste no contrato aprovado foi necessário nem feito.

## 5. Testes (T153 e exposição)

- `CoberturaOpenApiTest` (6 testes): documentação existe e é válida (**falha**, com orientação de geração, se faltar — verificado removendo o arquivo); 14 rotas = 14 operações documentadas, sem sobras; resumo, tag, respostas, exemplo nas respostas de sucesso e nos corpos de requisição; só `register` e `login` públicos e as 12 demais com Bearer e 401; parâmetros de caminho iguais aos das rotas; sem tokens reais nem senha do banco.
- `ExposicaoDaDocumentacaoTest` (6 execuções): UI habilitada em `local`/`testing`; desligada, sem rotas, em `production`/`staging`; a variável sobrescreve; em `testing`, `/api/documentation` e `/docs` respondem 200.

## 6. Resultados

Ver a seção "Verificação final" abaixo.

## 7. Verificação final

- `sail artisan test tests/Feature/Docs`: **12 aprovados** (145 asserções).
- `sail artisan test` (Unit, Feature, Arch, Meta, Concurrency e Docs, em série): **719 aprovados, 3051 asserções** (≈ 61 s); a linha de base era 707 / 2906; os Arch e a varredura de camadas continuam aprovados com `app/OpenApi`.
- `sail pint --test`: aprovado.
- Nenhum teste existente foi alterado; nenhum código de produção (Controllers, Requests, Services, Repositories, Resources, rotas, migrations) foi tocado.

## 8. Limitações

- A comparação com o contrato (T154) é ad hoc e não versionada, por determinação do `tasks.md`; o teste versionado (T153) garante cobertura das 14 operações, resposta, exemplo e segurança, mas não a equivalência total de schemas.
- O fluxo interativo na Swagger UI (T155) depende do navegador e do responsável: ver `swagger-manual.md`.
