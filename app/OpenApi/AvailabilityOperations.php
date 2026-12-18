<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Consulta de disponibilidade (US-05).
 */
final class AvailabilityOperations
{
    #[OA\Get(
        path: '/spaces/{space}/availability',
        tags: ['Availability'],
        summary: 'Consultar disponibilidade (US-05)',
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/SpaceId'),
            new OA\Parameter(name: 'date', in: 'query', required: true, description: 'Data local (America/Fortaleza), hoje ou futura', schema: new OA\Schema(type: 'string', format: 'date', example: '2027-01-20')),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Funcionamento, intervalos ocupados e livres, em ordem cronológica (CA-05.1 a CA-05.3)', content: new OA\JsonContent(ref: '#/components/schemas/AvailabilityResponse', example: ['data' => [
                'space_id' => 1,
                'date' => '2027-01-20',
                'timezone' => 'America/Fortaleza',
                'opening_time' => '08:00',
                'closing_time' => '18:00',
                'occupied' => [['starts_at' => '2027-01-20T10:00:00-03:00', 'ends_at' => '2027-01-20T11:00:00-03:00']],
                'free' => [
                    ['starts_at' => '2027-01-20T08:00:00-03:00', 'ends_at' => '2027-01-20T10:00:00-03:00'],
                    ['starts_at' => '2027-01-20T11:00:00-03:00', 'ends_at' => '2027-01-20T18:00:00-03:00'],
                ],
            ]])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 404, description: 'Espaço inexistente (qualquer perfil) ou inativo para usuário comum (CA-05.4)', content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Recurso não encontrado.', 'code' => 'not_found'])),
            new OA\Response(response: 409, description: 'Espaço inativo consultado por administrador (CA-05.4)', content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'O espaço está inativo.', 'code' => 'space_inactive'])),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
        ],
    )]
    public function show(): void {}
}
