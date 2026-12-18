<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Operações de reservas do usuário autenticado (US-06, US-07, US-08).
 */
final class ReservationOperations
{
    #[OA\Get(
        path: '/reservations',
        tags: ['Reservations'],
        summary: 'Listar minhas reservas, paginado — inclusive para administrador (CA-07.1, CA-07.4)',
        parameters: [
            new OA\Parameter(ref: '#/components/parameters/Page'),
            new OA\Parameter(ref: '#/components/parameters/PerPage'),
        ],
        responses: [
            new OA\Response(response: 200, description: 'Reservas do usuário autenticado, ordenadas por início decrescente', content: new OA\JsonContent(ref: '#/components/schemas/ReservationPage', example: ['data' => [Exemplos::RESERVA], 'meta' => Exemplos::META])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
        ],
    )]
    public function index(): void {}

    #[OA\Post(
        path: '/reservations',
        tags: ['Reservations'],
        summary: 'Criar reserva (US-06)',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/ReservationCreateRequest')),
        responses: [
            new OA\Response(response: 201, description: 'Reserva confirmada (CA-06.1)', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Reservation'),
            ], type: 'object', example: ['data' => Exemplos::RESERVA])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(
                response: 409,
                description: 'Sobreposição com reserva confirmada (CA-06.4, CA-06.6) ou espaço inativo (CA-06.2)',
                content: new OA\JsonContent(ref: '#/components/schemas/Error', examples: [
                    new OA\Examples(example: 'conflito', summary: 'Sobreposição', value: ['message' => 'O espaço já está reservado neste período.', 'code' => 'reservation_conflict']),
                    new OA\Examples(example: 'inativo', summary: 'Espaço inativo', value: ['message' => 'O espaço está inativo.', 'code' => 'space_inactive']),
                ]),
            ),
            new OA\Response(
                response: 422,
                description: 'Dados inválidos: campos ausentes, offset ausente, segundos diferentes de zero, início passado, fim ≤ início, dias locais diferentes, fora do funcionamento, space_id inexistente, chave user_id presente (CA-06.2, CA-06.3, CA-06.7)',
                content: new OA\JsonContent(ref: '#/components/schemas/ValidationError'),
            ),
        ],
    )]
    public function store(): void {}

    #[OA\Get(
        path: '/reservations/{reservation}',
        tags: ['Reservations'],
        summary: 'Detalhar minha reserva, inclusive cancelada (CA-07.2, CA-07.3)',
        parameters: [new OA\Parameter(ref: '#/components/parameters/ReservationId')],
        responses: [
            new OA\Response(response: 200, description: 'Reserva', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Reservation'),
            ], type: 'object', example: ['data' => Exemplos::RESERVA])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
        ],
    )]
    public function show(): void {}

    #[OA\Patch(
        path: '/reservations/{reservation}/cancel',
        tags: ['Reservations'],
        summary: 'Cancelar minha reserva antes do início (US-08)',
        parameters: [new OA\Parameter(ref: '#/components/parameters/ReservationId')],
        responses: [
            new OA\Response(response: 200, description: 'Reserva cancelada; registro preservado (CA-08.1)', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Reservation'),
            ], type: 'object', example: ['data' => Exemplos::RESERVA_CANCELADA])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 409, description: 'Já cancelada, em andamento ou passada (CA-08.4)', content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'A reserva não pode ser cancelada.', 'code' => 'reservation_not_cancellable'])),
        ],
    )]
    public function cancel(): void {}
}
