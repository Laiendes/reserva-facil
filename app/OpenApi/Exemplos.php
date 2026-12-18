<?php

namespace App\OpenApi;

/**
 * Exemplos fictícios reutilizados pelos atributos da documentação OpenAPI. Nenhum dado real.
 */
final class Exemplos
{
    public const USUARIO = ['id' => 1, 'name' => 'Ana Exemplo', 'email' => 'ana@example.test', 'role' => 'user'];

    public const ESPACO = ['id' => 1, 'name' => 'Sala Aurora', 'description' => 'Sala com projetor', 'capacity' => 8, 'opening_time' => '08:00', 'closing_time' => '18:00', 'is_active' => true];

    public const RESERVA = [
        'id' => 1,
        'space' => ['id' => 1, 'name' => 'Sala Aurora'],
        'starts_at' => '2027-01-20T10:00:00-03:00',
        'ends_at' => '2027-01-20T11:00:00-03:00',
        'status' => 'confirmed',
        'created_at' => '2027-01-10T09:00:00-03:00',
        'cancelled_at' => null,
    ];

    public const RESERVA_CANCELADA = [
        'id' => 1,
        'space' => ['id' => 1, 'name' => 'Sala Aurora'],
        'starts_at' => '2027-01-20T10:00:00-03:00',
        'ends_at' => '2027-01-20T11:00:00-03:00',
        'status' => 'cancelled',
        'created_at' => '2027-01-10T09:00:00-03:00',
        'cancelled_at' => '2027-01-11T08:30:00-03:00',
    ];

    public const META = ['current_page' => 1, 'per_page' => 15, 'total' => 1, 'last_page' => 1];
}
