# Evidência — Fase 17 / T161: rotas registradas

`sail artisan route:list` (completo): **22 rotas = 14 operações de negócio + 8 rotas auxiliares**. Nenhum prefixo duplicado (`/api/api`), nenhuma rota de exemplo (`/api/user`) e nenhuma rota `/` de boas-vindas.

## A. Operações de negócio aprovadas (14), todas sob `/api`

| # | Método | Caminho | Ação | Middleware de acesso |
|---|---|---|---|---|
| 1 | POST | `api/register` | `AuthController@register` | pública |
| 2 | POST | `api/login` | `AuthController@login` | pública, `throttle:login` |
| 3 | GET | `api/me` | `AuthController@me` | `auth:sanctum` |
| 4 | POST | `api/logout` | `AuthController@logout` | `auth:sanctum` |
| 5 | GET | `api/spaces` | `SpaceController@index` | `auth:sanctum` |
| 6 | POST | `api/spaces` | `SpaceController@store` | `auth:sanctum` + `admin` |
| 7 | GET | `api/spaces/{space}` | `SpaceController@show` | `auth:sanctum` |
| 8 | PATCH | `api/spaces/{space}` | `SpaceController@update` | `auth:sanctum` + `admin` |
| 9 | GET | `api/spaces/{space}/availability` | `AvailabilityController@show` | `auth:sanctum` |
| 10 | GET | `api/reservations` | `ReservationController@index` | `auth:sanctum` |
| 11 | POST | `api/reservations` | `ReservationController@store` | `auth:sanctum` |
| 12 | GET | `api/reservations/{reservation}` | `ReservationController@show` | `auth:sanctum` |
| 13 | PATCH | `api/reservations/{reservation}/cancel` | `ReservationController@cancel` | `auth:sanctum` |
| 14 | GET | `api/admin/reservations` | `AdminReservationController@index` | `auth:sanctum` + `admin` |

Públicas: apenas as operações 1 e 2. Protegidas: as outras 12. O mesmo conjunto é verificado automaticamente por `RotasProtegidasTest` e `CoberturaOpenApiTest`.

## B. Rotas auxiliares do framework e do Swagger (8), fora da contagem — para aprovação

| Método | Caminho | Origem |
|---|---|---|
| GET | `up` | verificação de saúde do Laravel |
| GET | `sanctum/csrf-cookie` | Sanctum (não usado por esta API de tokens Bearer) |
| GET | `storage/{path}` | disco local do framework |
| PUT | `storage/{path}` | disco local do framework (upload) |
| GET | `api/documentation` | Swagger UI (L5-Swagger; só em `local`/`testing`) |
| GET | `docs` | JSON da documentação (L5-Swagger) |
| GET | `docs/asset/{asset}` | ativos da Swagger UI |
| GET | `api/oauth2-callback` | L5-Swagger (callback OAuth2 da UI; sem uso nesta API) |

Observação para decisão do responsável: as rotas `storage/{path}` (GET e PUT) e `sanctum/csrf-cookie` são criadas por padrão pelo framework/pacote e **não** fazem parte do contrato; foram deixadas como estão, sem alteração de código. Em `APP_ENV=production` as 4 rotas do Swagger não são registradas (verificado em `openapi.md`).
