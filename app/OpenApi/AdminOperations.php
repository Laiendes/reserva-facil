<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Listagem administrativa de reservas (US-09).
 */
final class AdminOperations
{
    #[OA\Get(
        path: '/admin/reservations',
        tags: ['Admin'],
        summary: 'Listar todas as reservas com filtros, paginado — somente administrador (US-09)',
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
            new OA\Parameter(name: 'space_id', in: 'query', schema: new OA\Schema(type: 'integer', minimum: 1)),
            new OA\Parameter(name: 'from', in: 'query', description: 'Data local inicial (inclusiva); exige "to"', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'to', in: 'query', description: 'Data local final (inclusiva); exige "from"', schema: new OA\Schema(type: 'string', format: 'date')),
            new OA\Parameter(name: 'status', in: 'query', schema: new OA\Schema(type: 'string', enum: ['confirmed', 'cancelled'])),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Reservas (inclui canceladas e de espaços inativos), com responsável identificado (CA-09.1 a CA-09.3), ordenadas por início decrescente (`starts_at DESC`) com desempate por `id DESC`',
                content: new OA\JsonContent(ref: '#/components/schemas/AdminReservationPage', example: ['data' => [Exemplos::RESERVA + ['user' => ['id' => 2, 'name' => 'Bruno Exemplo', 'email' => 'bruno@example.test']]], 'meta' => Exemplos::META]),
            ),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
        ],
    )]
    public function index(): void {}
}
