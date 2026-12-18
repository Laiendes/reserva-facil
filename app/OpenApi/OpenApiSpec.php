<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Base da documentação OpenAPI (Plano R11): informações, servidor, segurança Bearer (Sanctum), tags e componentes
 * reutilizáveis (respostas de erro e parâmetros). Somente atributos de documentação; nenhuma lógica de negócio.
 * Fonte de verdade: specs/001-reserva-facil-mvp/contracts/openapi.yaml. Todos os valores de exemplo são fictícios.
 */
#[OA\OpenApi(security: [['bearerAuth' => []]])]
#[OA\Info(
    title: 'ReservaFácil API',
    version: '1.0.0-mvp',
    description: 'API REST de espaços compartilhados e reservas. Instantes: ISO 8601 com offset explícito (exemplo -03:00); entrada com segundos diferentes de zero é rejeitada. Todos os valores de exemplo são fictícios.',
)]
#[OA\Server(url: 'http://localhost/api')]
#[OA\SecurityScheme(securityScheme: 'bearerAuth', type: 'http', scheme: 'bearer')]
#[OA\Tag(name: 'Auth', description: 'US-01, US-02')]
#[OA\Tag(name: 'Spaces', description: 'US-03, US-04')]
#[OA\Tag(name: 'Availability', description: 'US-05')]
#[OA\Tag(name: 'Reservations', description: 'US-06, US-07, US-08')]
#[OA\Tag(name: 'Admin', description: 'US-09')]
#[OA\Response(
    response: 'Unauthenticated',
    description: 'Credencial ausente ou inválida (CA-02.5)',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Não autenticado.', 'code' => 'unauthenticated']),
)]
#[OA\Response(
    response: 'Forbidden',
    description: 'Perfil ou propriedade não permitem a operação',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Acesso não permitido.', 'code' => 'forbidden']),
)]
#[OA\Response(
    response: 'NotFound',
    description: 'Recurso inexistente',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Recurso não encontrado.', 'code' => 'not_found']),
)]
#[OA\Response(
    response: 'ValidationFailed',
    description: 'Dados de entrada inválidos',
    content: new OA\JsonContent(ref: '#/components/schemas/ValidationError'),
)]
#[OA\Response(
    response: 'TooManyAttempts',
    description: 'Tentativas de login excedidas',
    content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Muitas tentativas. Tente novamente mais tarde.', 'code' => 'too_many_attempts']),
)]
#[OA\Parameter(parameter: 'SpaceId', name: 'space', in: 'path', required: true, schema: new OA\Schema(type: 'integer', minimum: 1))]
#[OA\Parameter(parameter: 'ReservationId', name: 'reservation', in: 'path', required: true, schema: new OA\Schema(type: 'integer', minimum: 1))]
#[OA\Parameter(parameter: 'Page', name: 'page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 2147483647, default: 1))]
#[OA\Parameter(parameter: 'PerPage', name: 'per_page', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1, maximum: 100, default: 15))]
final class OpenApiSpec {}
