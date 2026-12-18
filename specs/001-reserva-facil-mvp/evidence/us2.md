# Evidências — US-02: Acessar e encerrar a sessão (Fase 5), T052–T062

Arquivo previsto na T062 (`evidence/us2.md`). Nenhuma senha, hash de senha ou token (em claro ou hash) consta nestas evidências.

## Execução (ordem do tasks.md)
- **T052–T054** (testes, escritos primeiro e vistos falhando): `tests/Feature/Auth/LoginTest.php` (14), `IdentificacaoTest.php` (7) e `LogoutTest.php` (5), em português, com tokens Sanctum **reais** emitidos por `POST /api/login` (sem `Sanctum::actingAs`). Auxiliares em `tests/Pest.php` (`emitirToken`, `chamarComToken`); `chamarComToken` chama `forgetGuards()` porque o guard guarda em memória o usuário já resolvido e a aplicação é reaproveitada entre requisições do mesmo teste; em produção cada requisição resolve o token de novo.
- **T055** `LoginRequest` (`email` e `password` obrigatórios; e-mail normalizado em minúsculas/`trim`).
- **T056** `UserRepository`: `findByEmail`, `issueToken(User, string): string` (`createToken`, sem expiração; `config/sanctum.php` `expiration = null`) e `revokeCurrentToken(User)` (apaga somente o `PersonalAccessToken` corrente).
- **T057** `AuthService`: `login` (e-mail inexistente e senha incorreta lançam a mesma `InvalidCredentialsException`; no caso de e-mail inexistente executa um `Hash::make` para custo comparável) e `logout`. Sem `createToken`/`currentAccessToken()`/`delete()`/consultas.
- **T058** `InvalidCredentialsException` (401, `invalid_credentials`, "Credenciais inválidas.").
- **T059** `LoginResource` (`data.token`, `token_type=Bearer`, `user` via `UserResource`).
- **T060** limitador `login` em `AppServiceProvider`: chave `e-mail normalizado|IP`, limites lidos de `config('reservafacil.login_throttle')` (5 por 60 s); excesso → exceção padrão do framework, renderizada como 429 `too_many_attempts` com `Retry-After`.
- **T061** `AuthController::login`, `me`, `logout` (finos) e rotas `POST login` (`throttle:login`), `GET me` e `POST logout` (`auth:sanctum`). `logout` → 204. O `auth:sanctum` e a identificação do usuário pelo framework ficaram intactos.
- **T062** execução abaixo.

## Verificações
- `sail pest tests/Feature/Auth`: **72 testes, 298 asserções, verdes** (US-01 preservada: 35; US-02: 37), já com os ajustes da revisão (abaixo).
- `sail pest` completo: **117 testes, 490 asserções, verdes**; guarda confirmou `reserva_facil_test`; só PostgreSQL.
- `sail pint --test`: verde.
- *Mutação:* com `revokeCurrentToken` sem apagar o token, 3 dos 5 testes de logout **falham**; restaurado, passam.
- Varredura de `createToken`, `currentAccessToken`, `->delete(`, `::query(`, `DB::`, `::create(`, `->where(`, `plainTextToken`, `PersonalAccessToken` em `app/Http`, `app/Services`, `app/Rules`, `app/Providers`, `app/Exceptions`: **nenhuma ocorrência** (só no `UserRepository`).
- Banco `reserva_facil` (desenvolvimento): 0 usuários e 0 tokens.
- Rotas de negócio no `route:list`: `POST api/register`, `POST api/login`, `GET api/me`, `POST api/logout`.

## Matriz de cobertura
| Critério | Testes |
|---|---|
| CA-02.1 | e-mail/senha como array ou objeto → 422 (não 500); login correto → 200 com `token`, `token_type=Bearer`, `user`; token autentica em `/me`; e-mail normalizado (maiúsculas/espaços); só o hash do token é persistido; token sem expiração; resposta sem senha/hash de senha/hash do token; 422 sem e-mail ou sem senha |
| CA-02.2 | senha incorreta e e-mail inexistente → mesma 401 e mesma mensagem; nenhum token emitido; 5 tentativas/min por e-mail+IP, 6ª → 429 `too_many_attempts` com `Retry-After`; bloqueio vale mesmo com senha correta; variações de maiúsculas compartilham o limite; outro e-mail e outro IP não são afetados; liberação após a janela de 1 min; **cinco logins bem-sucedidos bloqueiam a sexta (429), sem token adicional (5 tokens no banco)**; **NUL na senha (conta existente ou não) ou no meio do e-mail → mesma 401 genérica, sem token e sem 500** |
| CA-02.3 | `/me` devolve exatamente `id`, `name`, `email`, `role`; sem `password`, `remember_token`, token ou datas; identifica cada conta pelo próprio token; admin identificado; 401 padrão sem token, com token inexistente e malformado |
| CA-02.4 | logout → 204; o mesmo token passa a 401; outro token do mesmo usuário continua válido (contagem de tokens 2 → 1); tokens de outro usuário preservados; novo login após logout; logout sem token/token revogado → 401 |
| RN-01 / CA-02.5 (parcial) | 401 padrão para `/me` e `/logout` sem credencial válida (a verificação de todas as rotas protegidas é da Fase 13) |

---

## Ajustes do Code Review da Fase 5

Os testes foram escritos antes das correções e falharam (6 casos: 500 e 200 indevidos).

1. **Limitador `login`:** o e-mail só é normalizado quando `is_string`; arrays/objetos nunca são convertidos (antes, `(string) $array` gerava `Array to string conversion` → **500**). Entrada de tipo inválido chega ao `LoginRequest` e recebe 422 (`validation_failed`, `errors.email`); entra no balde de limite do IP com chave de e-mail vazia.
2. **`AuthService`:** o hash simulado para conta inexistente usa uma constante interna (`DUMMY_PASSWORD`) em vez da senha do cliente; custo comparável ao da verificação real (mesmo algoritmo e *rounds*). **Achado adicional:** o bcrypt do PHP ignora tudo depois de um NUL, então `"password\0"` **autenticava (200)** a conta com senha `password`; e NUL no e-mail/hash simulado gerava **500** (PostgreSQL rejeita NUL em texto; `Hash::make` rejeita NUL). Agora credenciais com NUL são tratadas como qualquer credencial incorreta: `InvalidCredentialsException` (401, mensagem genérica), sem consulta ao banco, sem token. A resposta é idêntica para contas existentes e inexistentes.
3. **Observação sobre NUL nas pontas do e-mail:** o middleware `TrimStrings` do framework remove caracteres de controle (inclusive NUL) no início/fim do e-mail, como faz com espaços, antes do código da aplicação; `ana@example.test\0` equivale a `ana@example.test` (mesma conta, mesma normalização já coberta para espaços). A senha é excluída desse *trim* e fica protegida pela regra do item 2. NUL no meio do e-mail é rejeitado (401). Se o responsável preferir rejeitar também o NUL nas pontas, é uma decisão nova (exigiria inspecionar o corpo bruto).
4. **Testes novos (LoginTest):** e-mail como array/objeto/número/booleano → 422; senha como array → 422; NUL (5 combinações) → 401 genérica, sem token; cinco logins corretos seguidos → sexta 429 sem `data` e sem token adicional.
5. **Evidência:** `phase5.md` renomeado para `us2.md` (nome da T062), único arquivo, sem duplicação.
