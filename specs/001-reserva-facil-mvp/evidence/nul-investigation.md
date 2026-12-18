# Investigação pontual: byte NUL interno em `name` no cadastro (CP17)

Data: 2026-12-18 · Banco: exclusivamente `reserva_facil_test` (confirmado por `getDatabaseName()`).

## Método
Teste temporário (removido depois) enviando `POST /api/register` com `name = "Ana\0Exemplo"` e e-mail/senha válidos, na pilha HTTP completa.

## Resultado real
- **HTTP 500 NÃO reproduzido.** A resposta foi **201**.
- A resposta JSON devolveu o nome com o NUL (`416e61 00 4578656d706c6f`).
- O valor lido do banco foi `Ana` (`416e61`): o driver `pdo_pgsql` trunca a string no primeiro NUL ao enviar o parâmetro, e o PostgreSQL não armazena NUL em `text`.

## Conclusão
Não há erro 500; há **truncamento silencioso** do nome (aceita 201 e grava `Ana`), diferente do que `StoreSpaceRequest`/`UpdateSpaceRequest` fazem (`not_regex:/\x00/` → 422).
Como o 500 não foi reproduzido, a autorização condicional (correção no `RegisterRequest` somente se houvesse 500) **não foi acionada**: **nenhum código de produção foi alterado** e o teste de regressão de prova (que falhava com 201) foi descartado para não deixar a suíte vermelha.
Decisão pendente do responsável: autorizar a mesma regra `not_regex:/\x00/` em `name` do `RegisterRequest` mais um teste de regressão (422 em `name`)?

## Correção autorizada (CP17)
Decisão do responsável: corrigir exclusivamente o truncamento em `name`.
1. Teste de regressão em `tests/Feature/Auth/CadastroTest.php` (CA-01.2): *"rejeita nome com byte nulo interno com 422 em name, sem criar conta"* — verifica 422, `code = validation_failed`, `errors.name` e nenhuma conta criada.
2. **Falhou antes da correção** (201 em vez de 422).
3. `RegisterRequest`: `'name' => ['required', 'string', 'max:255', 'not_regex:/\x00/']` (mesmo padrão de `StoreSpaceRequest`/`UpdateSpaceRequest`). Nenhum outro campo, Request, Service, Repository, migration ou contrato foi alterado.
4. Resultado: `CadastroTest` 36 passed (152 asserções); suíte completa **720 passed / 3055 asserções** (65,06 s); `pint --test` passou; OpenAPI regenerado sem erro.
Status: **corrigido e verificado por teste.**
