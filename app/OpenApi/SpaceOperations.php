<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Operações de espaços (US-03, US-04). Cadastro e edição são exclusivos de administrador.
 */
final class SpaceOperations
{
    #[OA\Get(
        path: '/spaces',
        tags: ['Spaces'],
        summary: 'Listar espaços (usuário comum vê apenas ativos; admin vê todos) (CA-04.1)',
        responses: [
            new OA\Response(response: 200, description: 'Lista de espaços (sem paginação; ordenada por nome)', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Space')),
            ], type: 'object', example: ['data' => [Exemplos::ESPACO]])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
        ],
    )]
    public function index(): void {}

    #[OA\Post(
        path: '/spaces',
        tags: ['Spaces'],
        summary: 'Cadastrar espaço — somente administrador (CA-03.1, CA-03.2, CA-03.4)',
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SpaceCreateRequest')),
        responses: [
            new OA\Response(response: 201, description: 'Espaço criado (ativo)', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Space'),
            ], type: 'object', example: ['data' => Exemplos::ESPACO])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
        ],
    )]
    public function store(): void {}

    #[OA\Get(
        path: '/spaces/{space}',
        tags: ['Spaces'],
        summary: 'Detalhar espaço (CA-04.1 a CA-04.3)',
        parameters: [new OA\Parameter(ref: '#/components/parameters/SpaceId')],
        responses: [
            new OA\Response(response: 200, description: 'Espaço', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Space'),
            ], type: 'object', example: ['data' => Exemplos::ESPACO])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 404, description: 'Inexistente, ou inativo para usuário comum (CA-04.2)', content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Recurso não encontrado.', 'code' => 'not_found'])),
        ],
    )]
    public function show(): void {}

    #[OA\Patch(
        path: '/spaces/{space}',
        tags: ['Spaces'],
        summary: 'Editar dados, horários e/ou status — somente administrador (CA-03.3, CA-03.5, CA-03.6)',
        parameters: [new OA\Parameter(ref: '#/components/parameters/SpaceId')],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/SpaceUpdateRequest', example: ['capacity' => 10])),
        responses: [
            new OA\Response(response: 200, description: 'Espaço atualizado', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/Space'),
            ], type: 'object', example: ['data' => Exemplos::ESPACO])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
            new OA\Response(response: 403, ref: '#/components/responses/Forbidden'),
            new OA\Response(response: 404, ref: '#/components/responses/NotFound'),
            new OA\Response(response: 409, description: 'Novo horário deixaria reserva confirmada futura/em andamento fora do funcionamento (CA-03.6)', content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'O novo horário conflita com reservas existentes.', 'code' => 'space_hours_conflict'])),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
        ],
    )]
    public function update(): void {}
}
