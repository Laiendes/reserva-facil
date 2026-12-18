<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

/**
 * Operações de autenticação (US-01, US-02): register e login são públicos; me e logout exigem Bearer.
 */
final class AuthOperations
{
    #[OA\Post(
        path: '/register',
        tags: ['Auth'],
        summary: 'Cadastrar conta comum (US-01)',
        security: [],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/RegisterRequest')),
        responses: [
            new OA\Response(response: 201, description: 'Conta comum criada (CA-01.1)', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/User'),
            ], type: 'object', example: ['data' => Exemplos::USUARIO])),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
        ],
    )]
    public function register(): void {}

    #[OA\Post(
        path: '/login',
        tags: ['Auth'],
        summary: 'Autenticar (US-02)',
        security: [],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(ref: '#/components/schemas/LoginRequest')),
        responses: [
            new OA\Response(response: 200, description: 'Token Bearer emitido (CA-02.1)', content: new OA\JsonContent(ref: '#/components/schemas/LoginResponse', example: ['data' => ['token' => '1|token-ficticio-nao-utilizar', 'token_type' => 'Bearer', 'user' => Exemplos::USUARIO]])),
            new OA\Response(response: 401, description: 'Credenciais inválidas, mensagem genérica (CA-02.2)', content: new OA\JsonContent(ref: '#/components/schemas/Error', example: ['message' => 'Credenciais inválidas.', 'code' => 'invalid_credentials'])),
            new OA\Response(response: 422, ref: '#/components/responses/ValidationFailed'),
            new OA\Response(response: 429, ref: '#/components/responses/TooManyAttempts'),
        ],
    )]
    public function login(): void {}

    #[OA\Get(
        path: '/me',
        tags: ['Auth'],
        summary: 'Identificar a própria conta (CA-02.3)',
        responses: [
            new OA\Response(response: 200, description: 'Conta autenticada', content: new OA\JsonContent(properties: [
                new OA\Property(property: 'data', ref: '#/components/schemas/User'),
            ], type: 'object', example: ['data' => Exemplos::USUARIO])),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
        ],
    )]
    public function me(): void {}

    #[OA\Post(
        path: '/logout',
        tags: ['Auth'],
        summary: 'Encerrar a sessão corrente (CA-02.4)',
        responses: [
            new OA\Response(response: 204, description: 'Token corrente revogado; outras sessões preservadas'),
            new OA\Response(response: 401, ref: '#/components/responses/Unauthenticated'),
        ],
    )]
    public function logout(): void {}
}
