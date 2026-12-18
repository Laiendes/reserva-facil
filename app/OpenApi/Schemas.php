<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Schemas da documentação OpenAPI, equivalentes a components.schemas do contrato aprovado. Exemplos fictícios.
 */
#[OA\Schema(schema: 'Error', required: ['message', 'code'], properties: [
    new OA\Property(property: 'message', type: 'string'),
    new OA\Property(property: 'code', type: 'string'),
])]
#[OA\Schema(schema: 'ValidationError', required: ['message', 'code', 'errors'], properties: [
    new OA\Property(property: 'message', type: 'string', example: 'Os dados informados são inválidos.'),
    new OA\Property(property: 'code', type: 'string', example: 'validation_failed'),
    new OA\Property(
        property: 'errors',
        type: 'object',
        additionalProperties: new OA\AdditionalProperties(type: 'array', items: new OA\Items(type: 'string')),
        example: ['starts_at' => ['O início não pode estar no passado.']],
    ),
])]
#[OA\Schema(schema: 'User', properties: [
    new OA\Property(property: 'id', type: 'integer', example: 1),
    new OA\Property(property: 'name', type: 'string', example: 'Ana Exemplo'),
    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'ana@example.test'),
    new OA\Property(property: 'role', type: 'string', enum: ['user', 'admin']),
])]
#[OA\Schema(
    schema: 'RegisterRequest',
    required: ['name', 'email', 'password', 'password_confirmation'],
    description: 'As chaves role e is_admin não podem estar presentes, nem com valor nulo ou vazio; a presença gera 422 (CA-01.3)',
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Ana Exemplo'),
        new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 255, example: 'ana@example.test'),
        new OA\Property(property: 'password', type: 'string', format: 'password', minLength: 8, example: 'senha-ficticia-123'),
        new OA\Property(property: 'password_confirmation', type: 'string', format: 'password', example: 'senha-ficticia-123'),
    ],
)]
#[OA\Schema(schema: 'LoginRequest', required: ['email', 'password'], properties: [
    new OA\Property(property: 'email', type: 'string', format: 'email', example: 'ana@example.test'),
    new OA\Property(property: 'password', type: 'string', format: 'password', example: 'senha-ficticia-123'),
])]
#[OA\Schema(schema: 'LoginResponse', properties: [
    new OA\Property(property: 'data', type: 'object', properties: [
        new OA\Property(property: 'token', type: 'string', description: 'Token Bearer; mostrado somente nesta resposta', example: '1|token-ficticio-nao-utilizar'),
        new OA\Property(property: 'token_type', type: 'string', example: 'Bearer'),
        new OA\Property(property: 'user', ref: '#/components/schemas/User'),
    ]),
])]
#[OA\Schema(schema: 'Space', properties: [
    new OA\Property(property: 'id', type: 'integer', example: 1),
    new OA\Property(property: 'name', type: 'string', example: 'Sala Aurora'),
    new OA\Property(property: 'description', type: 'string', nullable: true, example: 'Sala com projetor'),
    new OA\Property(property: 'capacity', type: 'integer', minimum: 1, example: 8),
    new OA\Property(property: 'opening_time', type: 'string', description: 'HH:MM local', example: '08:00'),
    new OA\Property(property: 'closing_time', type: 'string', description: 'HH:MM local', example: '18:00'),
    new OA\Property(property: 'is_active', type: 'boolean', example: true),
])]
#[OA\Schema(schema: 'SpaceCreateRequest', required: ['name', 'capacity', 'opening_time', 'closing_time'], properties: [
    new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Sala Aurora'),
    new OA\Property(property: 'description', type: 'string', nullable: true, example: 'Sala com projetor'),
    new OA\Property(property: 'capacity', type: 'integer', minimum: 1, example: 8),
    new OA\Property(property: 'opening_time', type: 'string', example: '08:00'),
    new OA\Property(property: 'closing_time', type: 'string', description: 'Posterior a opening_time', example: '18:00'),
])]
#[OA\Schema(schema: 'SpaceUpdateRequest', description: 'Todos os campos são opcionais (atualização parcial)', properties: [
    new OA\Property(property: 'name', type: 'string', maxLength: 255),
    new OA\Property(property: 'description', type: 'string', nullable: true),
    new OA\Property(property: 'capacity', type: 'integer', minimum: 1, example: 10),
    new OA\Property(property: 'opening_time', type: 'string', example: '08:00'),
    new OA\Property(property: 'closing_time', type: 'string', example: '18:00'),
    new OA\Property(property: 'is_active', type: 'boolean'),
])]
#[OA\Schema(schema: 'Interval', properties: [
    new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', example: '2027-01-20T10:00:00-03:00'),
    new OA\Property(property: 'ends_at', type: 'string', format: 'date-time', example: '2027-01-20T11:00:00-03:00'),
])]
#[OA\Schema(schema: 'AvailabilityResponse', properties: [
    new OA\Property(property: 'data', type: 'object', properties: [
        new OA\Property(property: 'space_id', type: 'integer', example: 1),
        new OA\Property(property: 'date', type: 'string', format: 'date', example: '2027-01-20'),
        new OA\Property(property: 'timezone', type: 'string', example: 'America/Fortaleza'),
        new OA\Property(property: 'opening_time', type: 'string', example: '08:00'),
        new OA\Property(property: 'closing_time', type: 'string', example: '18:00'),
        new OA\Property(property: 'occupied', type: 'array', items: new OA\Items(ref: '#/components/schemas/Interval')),
        new OA\Property(property: 'free', type: 'array', items: new OA\Items(ref: '#/components/schemas/Interval')),
    ]),
])]
#[OA\Schema(
    schema: 'ReservationCreateRequest',
    required: ['space_id', 'starts_at', 'ends_at'],
    description: 'A chave user_id não pode estar presente, nem com valor nulo ou vazio (422); o responsável é sempre o usuário autenticado (CA-06.7)',
    properties: [
        new OA\Property(property: 'space_id', type: 'integer', example: 1),
        new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', example: '2027-01-20T10:00:00-03:00'),
        new OA\Property(property: 'ends_at', type: 'string', format: 'date-time', example: '2027-01-20T11:00:00-03:00'),
    ],
)]
#[OA\Schema(schema: 'Reservation', properties: [
    new OA\Property(property: 'id', type: 'integer', example: 1),
    new OA\Property(property: 'space', type: 'object', properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', example: 'Sala Aurora'),
    ]),
    new OA\Property(property: 'starts_at', type: 'string', format: 'date-time', example: '2027-01-20T10:00:00-03:00'),
    new OA\Property(property: 'ends_at', type: 'string', format: 'date-time', example: '2027-01-20T11:00:00-03:00'),
    new OA\Property(property: 'status', type: 'string', enum: ['confirmed', 'cancelled']),
    new OA\Property(property: 'created_at', type: 'string', format: 'date-time', example: '2027-01-10T09:00:00-03:00'),
    new OA\Property(property: 'cancelled_at', type: 'string', format: 'date-time', nullable: true),
])]
#[OA\Schema(schema: 'AdminReservation', allOf: [
    new OA\Schema(ref: '#/components/schemas/Reservation'),
    new OA\Schema(properties: [
        new OA\Property(property: 'user', type: 'object', description: 'Responsável, sem segredos', properties: [
            new OA\Property(property: 'id', type: 'integer', example: 1),
            new OA\Property(property: 'name', type: 'string', example: 'Ana Exemplo'),
            new OA\Property(property: 'email', type: 'string', format: 'email', example: 'ana@example.test'),
        ]),
    ]),
])]
#[OA\Schema(schema: 'PageMeta', properties: [
    new OA\Property(property: 'current_page', type: 'integer', example: 1),
    new OA\Property(property: 'per_page', type: 'integer', example: 15),
    new OA\Property(property: 'total', type: 'integer', example: 1),
    new OA\Property(property: 'last_page', type: 'integer', example: 1),
])]
#[OA\Schema(schema: 'ReservationPage', properties: [
    new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/Reservation')),
    new OA\Property(property: 'meta', ref: '#/components/schemas/PageMeta'),
])]
#[OA\Schema(schema: 'AdminReservationPage', properties: [
    new OA\Property(property: 'data', type: 'array', items: new OA\Items(ref: '#/components/schemas/AdminReservation')),
    new OA\Property(property: 'meta', ref: '#/components/schemas/PageMeta'),
])]
final class Schemas {}
