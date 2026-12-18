# Evidências — Fase 4 (US-01: Cadastrar conta comum), T044–T051

## Execução (ordem do tasks.md)
- **T044** `tests/Feature/Auth/CadastroTest.php` (escrito primeiro): 30 casos em português com *datasets*, rastreáveis a CA-01.1–CA-01.4 e RN-13 no próprio título.
- **T045** `app/Repositories/UserRepository.php`: `emailExists` e `create` (perfil fixado em `UserRoleEnum::User` no Repository; `role` não é preenchível). Violação do índice único → `ValidationException` em `email` (422). A gravação roda em transação própria (aninhada = *savepoint*), pois no PostgreSQL uma violação de unicidade aborta a transação envolvente (detectado pelo teste da corrida, `25P02`).
- **T046** `app/Rules/EmailNotTakenRule.php`: usa `UserRepository::emailExists` (sem query ad hoc).
- **T047** `app/Http/Requests/RegisterRequest.php`: `name`, `email` (minúsculas em `prepareForValidation`, formato, `EmailNotTakenRule`), `password` (`min:8`, `confirmed`, sem complexidade); `role`/`is_admin` com a regra `missing`, mais *fallback* `array_key_exists` em `after()`.
- **T048** `app/Http/Resources/UserResource.php`: `id`, `name`, `email`, `role`.
- **T049** `app/Services/UserService.php` (`register`; sem queries; repassa só `name`, `email`, `password`).
- **T050** `app/Http/Controllers/Api/AuthController.php` (`register`, fino, 201) e `POST register` em `routes/api.php` (URL final `POST /api/register`). Nada de login/logout/token (US-02).
- **T051** execução abaixo.

## Verificações (T051)
- `sail pest tests/Feature/Auth/CadastroTest.php`: **30 testes, 123 asserções, verdes**.
- `sail pest` completo: **75 testes, 315 asserções, verdes** (12 guarda, 12 `BusinessClock`, 21 formato de erro/admin, 30 cadastro). Guarda confirmou `reserva_facil_test` antes do `RefreshDatabase`; só PostgreSQL.
- `sail pint --test`: verde.
- Varredura: nenhuma chamada de Eloquent/`DB`/persistência em `app/Http`, `app/Services` ou `app/Rules`.
- Banco de desenvolvimento `reserva_facil`: 0 usuários (nenhum dado de teste fora de `reserva_facil_test`).
- `route:list`: `POST api/register` é a única rota de negócio.

## Matriz de cobertura
| Critério | Testes |
|---|---|
| CA-01.1 | cria conta comum (201, `role=user`, persistida); normaliza e-mail; senha de 8 caracteres sem complexidade |
| CA-01.2 | dataset de 9 entradas inválidas (sem/vazio nome, sem/inválido/sem domínio e-mail, sem senha, senha curta, sem/diferente confirmação) sem criar conta; e-mail duplicado; duplicado com maiúsculas; corrida (violação do índice único → 422) |
| CA-01.3 / RN-13 | `role` e `is_admin` presentes com `"admin"`, `"user"`, `true`, `null`, vazio e `0` (12 casos) → 422 sem conta; nunca cria administrador |
| CA-01.4 | respostas de sucesso e de erro sem senha/hash; senha armazenada só como hash verificável |

---

## Ajustes do Code Review da Fase 4

1. **Hash explícito no Service.** `UserService::register` aplica `Hash::make()` à senha antes de chamar o `UserRepository`. O cast `hashed` do Model foi mantido: ele preserva um valor já hasheado com a configuração atual, então **não há hash duplo** (teste: a senha original verifica com `Hash::check` contra o valor armazenado, algoritmo `bcrypt`).
2. **Senha em formato de hash bcrypt (CA-01.4).** Novo teste envia como senha uma string bcrypt válida: o valor enviado **não** é armazenado diretamente; `Hash::check` valida a string enviada (e não a senha que a originou); a resposta não contém a senha, o valor enviado nem o hash armazenado. *Verificação por mutação:* sem o `Hash::make` do Service o teste **falha** (o cast guardaria a string enviada como hash); com ele, passa.
3. **Constraint real.** Nomes no PostgreSQL (`pg_constraint`): `users_email_unique` (u) e `users_pkey` (p). O Repository converte em erro de `email` **somente** quando a mensagem da violação cita `users_email_unique`; qualquer outra violação é relançada. Transação própria/*savepoint* preservados. Teste com colisão real de `users_pkey` (id explícito igual ao próximo valor da sequência): propaga `UniqueConstraintViolationException` e não cria conta.
4. **Corrida.** O teste do Repository agora verifica que a `ValidationException` tem **somente** o campo `email`. Novo teste pelo endpoint: só `emailExists` é substituído (parcial) para a regra não enxergar o e-mail existente; a gravação e o índice único são **reais** → HTTP 422, `code=validation_failed`, `errors.email`, nenhuma conta nova. Nenhuma exceção do PostgreSQL é simulada.
5. **`bail`** como primeira regra de `email` em `RegisterRequest`. Teste: e-mail inválido → 422 sem chamar `UserRepository::emailExists` (expectativa `never()`).
6. **Convenção:** a propriedade injetada passou a `$userRepository` em `UserService` e `EmailNotTakenRule`.
7. **Informação sensível:** o teste verifica individualmente `password` e `password_confirmation`, em `data` e na raiz da resposta, nas respostas de sucesso e de erro.
8. **Resultados:** `sail pest tests/Feature/Auth`: **35 testes, 148 asserções, verdes**. `sail pest` completo: **80 testes, 340 asserções, verdes** (banco `reserva_facil_test` confirmado pela guarda). `sail pint --test`: verde. Sem novas dependências; T052 e a Fase 5 não iniciadas.

### Matriz atualizada (acréscimos)
| Critério | Testes novos |
|---|---|
| CA-01.2 | corrida (Repository: só `email`); corrida pelo endpoint (422 com índice real); outra violação de unicidade não vira e-mail duplicado; `bail` sem consulta ao Repository |
| CA-01.4 | senha em formato bcrypt não é armazenada diretamente; hash único verificável; ausência individual de `password` e `password_confirmation` |
