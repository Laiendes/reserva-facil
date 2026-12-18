# Evidência — US-05: Consultar disponibilidade (Fase 9, T094–T102)

## Implementação

| Camada | Arquivo | Conteúdo |
|--------|---------|----------|
| Support (puro) | `app/Support/AvailabilityCalculator.php` | `calculate(date, abertura, fechamento, reservas, agora)`: ordena ocupados; livres = funcionamento menos ocupados, `[início, fim)`, sem duração zero/negativa; se `date` é o dia local de "agora", o início livre é `max(abertura, ceilToMinute(agora))`. Sem banco nem relógio próprio. |
| Form Request | `app/Http/Requests/AvailabilityRequest.php` | `date`: obrigatória, string, `^\d{4}-\d{2}-\d{2}$`, `date_format:Y-m-d` e não anterior a `BusinessClock::today()` (dia local, não UTC). Acessor `queryDate()` (o nome `date()` conflita com `Illuminate\Http\Request::date`). |
| Repository | `app/Repositories/ReservationRepository.php` | `confirmedIntersecting(spaceId, windowStart, windowEnd)`: só confirmadas do espaço, `starts_at < fim_janela` e `ends_at > início_janela`, ordenadas; seleciona apenas `id, space_id, starts_at, ends_at, status` (sem dados do responsável); bindings como texto UTC `Y-m-d H:i:s.uP` (decisão da Fase 3). |
| Service | `app/Services/AvailabilityService.php` | Lê um único instante de referência (`BusinessClock::now()`), revalida que `date` não é passada em America/Fortaleza (422 em `date`) e passa o mesmo instante ao Calculator. Espaço via `SpaceRepository::findById`: inexistente → 404; inativo → 404 (comum) ou `SpaceInactiveException` 409 (admin); janela do dia local por `BusinessClock::dayBounds`; "agora" por `BusinessClock::now()`. |
| Resource | `app/Http/Resources/AvailabilityResource.php` | `space_id, date, timezone, opening_time, closing_time, occupied, free`; instantes em `-03:00`; sem consultas; intervalos só com `starts_at`/`ends_at`. |
| Controller / rota | `AvailabilityController`, `routes/api.php` | `GET spaces/{space}/availability` (`whereNumber`) sob `auth:sanctum`; `RouteId::parse` antes da conversão para int. |

## Cobertura dos critérios de aceite

| Critério | Testes |
|----------|--------|
| CA-05.1 | Unit: ordenação, livres entre reservas, adjacentes, hoje 10:15:30 → 10:16, 10:15:00 mantido, reserva em andamento, antes da abertura, data futura ignora o relógio, "hoje" pelo dia local. Feature: funcionamento + ocupados + livres em ordem, offset -03:00, campos do contrato, hoje com arredondamento, admin consulta espaço ativo. |
| CA-05.2 | confirmadas ocupam; canceladas e outro espaço não; reservas de outros dias locais não entram. |
| CA-05.3 | dia sem reservas (funcionamento livre); totalmente ocupado → `free` vazio; hoje após o fechamento → vazio (inclui 17:59:30 → 18:00 sem duração); sem livres de duração zero; livre mínimo de 1 min. |
| CA-05.4 | data ausente/vazia/passada/texto/inexistente/formato errado/com horário/vetor → 422 (`date`); inexistente → 404 (comum e admin); id fora do intervalo/não numérico → 404; inativo → 404 (comum) e 409 `space_inactive` (admin); sem nomes/e-mails de responsáveis (comum e admin); 401 sem token e com token inválido. |
| CA-05.5 | consulta não altera nenhuma linha de `reservations`; horário livre na consulta é revalidado na criação (409 `reservation_conflict` depois que outra pessoa reservou); nova consulta reflete a reserva criada. |
| RN-05, RN-07 | funcionamento aplicado ao cálculo; canceladas não bloqueiam. |

Tokens Sanctum reais; reservas por factory (inclusive `cancelled`); criação via `POST /api/reservations` só no CA-05.5.

## Resultados

- Testes US-05: 52 passando, 185 asserções (Unit `AvailabilityCalculatorTest` 17 execuções, contando os datasets, + Feature `DisponibilidadeTest` 35 execuções; escritos antes da implementação, falhavam por classe inexistente).
- Suíte completa: 419 testes, 1686 asserções, todos passando.
- `sail pint --test`: aprovado.
- Varredura de camadas: nenhuma consulta/`DB::`/`where`/`save`/lock em Service, Controller, Resource ou Calculator.
- Mutações: (1) trocar `ceilToMinute` por truncamento → 4 testes falham; (2) remover o filtro `status = confirmed` do Repository → 2 testes falham; restaurados, os testes passam.
- Banco de testes: `reserva_facil_test` (guarda do `TestCase`, só PostgreSQL).
- `route:list`: `GET api/spaces/{space}/availability` → `AvailabilityController@show`.

## Divergências do plano

- Nenhuma de comportamento. Apenas o nome do acessor do Request (`queryDate()`), por conflito com método do framework.
- Com `date` inválida e id inexistente, vence o 422 (o Form Request roda antes do Controller); coerente com a ordem validação → recurso.

Sem T103, Fase 10, commit ou push. Estratégia de concorrência, migrations e Exclusion Constraint intactas.

## Ajustes do Code Review do Checkpoint 9

| # | Ajuste | Resultado |
|---|--------|-----------|
| 1 | Virada do dia entre o Form Request e o cálculo | `AvailabilityService` obtém um único instante (`BusinessClock::now()`), revalida `date < dia local desse instante` → `ValidationException` no campo `date` (422, padrão existente) e passa o mesmo instante ao `AvailabilityCalculator`. Teste determinístico (CA-05.1, CA-05.4): `BusinessClock` substituído para que `today()` (Request) devolva 18/01 e `now()` (Service) devolva 19/01 00:00:30 local; consulta de 18/01 → 422 com `errors.date`. Outro teste prova que o mesmo instante alimenta o cálculo de hoje (10:15:30 → livre a partir de 10:16). Mutação: sem a revalidação o teste de virada falha; restaurada, passa. |
| 2 | Teste da virada de dia UTC | Substituído: espaço 08:00–23:00, reserva confirmada 21:30–22:30 locais de 20/01 (00:30Z–01:30Z de 21/01, confirmado no teste). Dia 20: ocupado `21:30-22:30`, livres `08:00-21:30` e `22:30-23:00`. Dia 21: sem ocupados, livre `08:00-23:00`. Reservas de 19/01 e 22/01 preservadas na verificação. Repository inalterado. |
| 3 | Contagem de testes | Conferida por execução, incluindo datasets: Unit 17 (e não 15), Feature 35, total 52. |

Verificações: US-05 52 testes / 185 asserções; suíte completa 419 testes / 1686 asserções; `pint --test` aprovado. Sem alteração em requisitos, contratos, migrations, dependências ou concorrência. Sem T103, Fase 10, commit ou push.
