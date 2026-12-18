# Evidência — Fase 13: Testes transversais, arquitetura e rastreabilidade (T127–T133)

## Arquivos

| Tarefa | Arquivo | Conteúdo |
|--------|---------|----------|
| T127 | `tests/Feature/Auth/RotasProtegidasTest.php` | CA-02.5 / RN-01 para as **12 operações protegidas** |
| T128 | `tests/Arch/CamadasTest.php` | Pest Arch (já instalado) |
| T129 | `tests/Arch/AcessoADadosTest.php`, `tests/Support/AnalisadorDeCamadas.php` | varredura de código-fonte e verificação de R14 |
| T130 | `tests/Feature/Reservations/ValidacaoDeReservaTest.php` | omissão pontual: RN-04 (2 testes novos, nenhum existente alterado) |
| T131 | `tests/Meta/RastreabilidadeTest.php` | CA/RN × especificação × testes |
| T132 | `evidence/test-coverage-check.md` | matriz de rastreabilidade, 14 casos de borda e "outros casos" |
| — | `phpunit.xml` | duas suítes novas, `Arch` e `Meta`, para que `sail artisan test` as execute (as pastas `tests/Arch` e `tests/Meta` estavam fora das suítes) |

## T127 — CA-02.5 / RN-01

12 operações, cada uma com o **método correto e entrada válida** (corpo válido, ids numéricos, `date` futura, paginação válida): `POST logout`, `GET me`, `GET spaces`, `GET spaces/{space}`, `POST spaces`, `PATCH spaces/{space}`, `GET spaces/{space}/availability`, `POST reservations`, `GET reservations`, `GET reservations/{reservation}`, `PATCH reservations/{reservation}/cancel`, `GET admin/reservations`.

- Sem credencial → 401 `{"message":"Não autenticado.","code":"unauthenticated"}` nas 12.
- Credencial inválida (token desconhecido bem formado e token malformado) → o mesmo 401 nas 12; token revogado → 401 nas 12; token inválido nas rotas de administração → 401 (e não 403).
- **Prova de que o 401 vem da autenticação:** cada linha resolve, via `Route::getRoutes()->match`, para a URI e o método esperados com o middleware `auth:sanctum`, e a mesma entrada, com credencial válida, não retorna 401, 405, 422 nem 500 (404 legítimo para ids inexistentes).
- O conjunto das 12 é **idêntico** ao das rotas de negócio registradas menos cadastro e login; as **únicas** rotas de negócio públicas são `POST api/register` e `POST api/login`; ao todo 14 operações de negócio.
- Mutações: renomear a rota `me` (fica sem correspondência) → 6 falhas; tornar `GET spaces` pública → 7 falhas.

## T128 — Pest Arch (`CamadasTest`)

- Controllers, Resources, Requests, Middleware e Services **não usam** `DB`, `Illuminate\Database\Query`, `Eloquent\Builder`, `Eloquent\Relations` nem `Laravel\Sanctum`; Models podem ser usados como tipos.
- Controllers não conhecem Repositories; Resources não conhecem Repositories nem Services; Services não dependem da camada HTTP; Repositories não dependem de HTTP nem de Services; Models não dependem de camadas superiores.
- `DB` só é usado em `App\Repositories`.
- Sufixos e bases: Controller, Request (estende `FormRequest`), Resources (estendem `JsonResource`), Service, Repository, `Enum` (são enums), Exception; sem funções de depuração; sem dependência de classes de teste.
- Reflexão: todo parâmetro e propriedade que recebe um Repository tem nome terminado em `Repository`; só existem os três Repositories do plano.
- Mutações: `DB::` num Controller → 3 falhas (inclui as de Arch); `->save()` num Service → falha na varredura; `Model::query()` num Resource → falha na varredura; parâmetro de Repository renomeado → falha; `now()` em `cancelIfEligible` → falha.

## T129 — Varredura de código (`AcessoADadosTest`)

- Analisa `app/Services`, `app/Http/{Controllers,Resources,Requests,Middleware}`, `app/Console`, `app/Providers`, `app/Rules`, `app/Support` e `app/Exceptions`, sem comentários nem textos entre aspas (via `token_get_all`).
- Reprova: chamadas estáticas em Models importados (`Model::query()`, `::find()`…, exceto `Model::class`), `DB::`, e chamadas de instância de persistência/relação/lock/transação/token (`save`, `update`, `delete`, `fill`, `create`, `load`, `refresh`, `newQuery`, `lockForUpdate`, `transaction`, `tokens`, `createToken`, `currentAccessToken`…) cujo receptor **não** termina em `Repository` (Services chamando Repositories). **Revisão CP13:** o sufixo `Service` isenta **somente `create` e `update`** (Controllers chamando métodos de negócio dos Services); `save()`, `createToken()`, `load()`, `newQuery()` etc. continuam proibidos mesmo em `...Service`. Variáveis que a varredura reconhece como Model (`$x = new Model`, `$x = Model::...` ou parâmetro tipado com Model importado) nunca são isentas, qualquer que seja o nome (inclusive `...Service` ou `...Repository`). `app/Providers` passou a ser analisado.
- **Sem falsos positivos** verificados por fixtures: Models como tipos e leitura de atributos, `Model::class`, Repositories injetados (inclusive em várias linhas), Controllers chamando Services, comentários e docblocks, textos entre aspas, `$request->query(...)`, Enums e coleções.
- **25 fixtures de violação** (as 17 originais — a contagem de 16 do relatório anterior estava errada — mais 8 da revisão do CP13) reprovam como esperado (inclusive cadeias em várias linhas e receptores de nome parecido).
- R14: o método `cancelIfEligible` não contém `now()`, `NOW()`, `CURRENT_TIMESTAMP`, `statement_timestamp`, `transaction_timestamp`; contém **uma** leitura de `clock_timestamp()`, posterior ao `lockForUpdate` e anterior ao `update`.
- Limites conhecidos: a convenção de nomes não substitui a revisão das responsabilidades; o acesso tardio a uma relação não carregada (`$reserva->space`) não é detectável estaticamente e é coberto pelos testes de N+1 (US-07 e US-09).

## Ajustes do Code Review do CP13

1. **`RotasProtegidasTest` (controle positivo):** agora, para cada uma das 12 operações, cria administrador autenticado por login real, espaço ativo e reserva confirmada **do próprio administrador**, em um dia local 10 dias após o `clock_timestamp()` real do PostgreSQL (margem ampla para o cancelamento). Verifica o código **exato** do contrato: logout 204; `POST spaces` e `POST reservations` 201; as demais 200 (e, no cancelamento, que a reserva ficou `cancelled`). Os datasets de credencial ausente, inválida, malformada e revogada foram preservados (64 execuções, 154 asserções).
2. **`AnalisadorDeCamadas`:** isenção de `Service` restrita a `create`/`update`; Models em variáveis `...Service`/`...Repository` não são isentos; `app/Providers` incluído. 8 fixtures de violação novas (`save`, `createToken`, `load`, `newQuery` em `...Service`; Model atribuído/buscado/tipado em variável `...Service`; Model em variável `...Repository`). Fixture legítima de Controllers chamando `create()`/`update()` de Services preservada. Total: **25 fixtures de violação** (o relatório anterior dizia 16; a lista original tinha 17) e 9 legítimas.
3. **`RastreabilidadeTest`:** comentários e docblocks são removidos (`token_get_all`) antes de extrair títulos e grupos, na **mesma função** `idsDoCodigoDeTeste()` usada na varredura real e nas fixtures. Novas fixtures: `it()` comentado (linha, bloco e docblock) e `group()` comentado não contam. IDs inexistentes e a exceção temporária de CA-06.6 foram preservados (a exceção só sai na Fase 14).

## T130 / T131 — Rastreabilidade (`tests/Meta`)

- `SPECIFICATION.md` define **42 CA e 14 RN**, e `spec.md` define os mesmos.
- 41 dos 42 CA aparecem em **título de teste ou grupo** (não apenas em comentário); as 14 RN também. **CA-06.6 aguarda a Fase 14** e o teste exige que ele continue sem citação até lá.
- Nenhum teste cita CA/RN inexistente na especificação.
- Mutações: citar `CA-99.9` → falha; citar `CA-06.6` antes da hora → 2 falhas; deixar um CA só em comentário → falha.
- Nenhum teste existente foi alterado para criar referências. A única omissão real (RN-04, só em comentário) foi corrigida com testes novos e genuínos (T130).

## T132 — Matriz e casos de borda

Ver `test-coverage-check.md`: todas as linhas do plano, os **14 casos de borda de intervalo** e os 6 "outros casos" relacionados a testes existentes. **Lacunas dentro do escopo atual: nenhuma** (além de RN-04, corrigida).

## Dependem de fases posteriores (não declarados como cobertos)

CA-06.6; a prova definitiva de RN-09; cancelamento duplo concorrente (CA-08.4); concorrência criação × desativação e criação × horário (CA-03.5/CA-03.6); SC-001. Contrato OpenAPI × rotas gerado: Fase 15. Detalhes em `test-coverage-check.md`, seção 2.

## T133 — Resultados

- `sail artisan test` (todas as suítes): **681 testes, 2617 asserções, todos passando**.
- Novos nesta fase: RotasProtegidas 64, CamadasTest 18, AcessoADadosTest 37 (eram 29), RastreabilidadeTest 10 (eram 8), e 4 execuções de RN-04 (3 linhas de dataset + 1) em `ValidacaoDeReservaTest`.
- `sail pint --test`: aprovado.
- Banco de testes: `reserva_facil_test` (guarda do `TestCase`, só PostgreSQL); os testes de Arch e Meta não acessam banco.

## Não conformidades no código de produção

**Nenhuma encontrada.** Nenhum código de produção foi alterado nesta fase.

## Observações

- A isenção de receptores `...Service` ficou restrita a `create`/`update` e não vale para variáveis reconhecidamente Model. Limite residual: um Model obtido por meio que a varredura não enxerga (ex.: retorno de método) e nomeado `...Service` ainda poderia chamar `create`/`update`; é coberto pelas regras de Arch (Controllers/Services não usam Eloquent Builder/DB) e pela revisão humana. O scanner não é um analisador estático completo.
- Sem T134, Fase 14, testes de concorrência real, Swagger, CI remota, commit ou push.
