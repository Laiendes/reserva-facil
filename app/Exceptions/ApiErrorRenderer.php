<?php

namespace App\Exceptions;

use App\Exceptions\Domain\DomainException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Renders every failure of an api/* route in the single format {message, code, errors?}.
 * It never exposes stack traces, SQL or internals, even with APP_DEBUG=true.
 */
class ApiErrorRenderer
{
    /** Lowercase names: headers are matched case-insensitively and forwarded with their original spelling. */
    private const FORWARDED_HEADERS = ['retry-after', 'x-ratelimit-limit', 'x-ratelimit-remaining', 'x-ratelimit-reset', 'allow'];

    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        if ($e instanceof DomainException) {
            return $this->error($e->getMessage(), $e->errorCode(), $e->status());
        }

        if ($e instanceof ValidationException) {
            return $this->error('Os dados informados são inválidos.', 'validation_failed', 422, ['errors' => $e->errors()]);
        }

        if ($e instanceof AuthenticationException) {
            return $this->error('Não autenticado.', 'unauthenticated', 401);
        }

        if ($e instanceof HttpExceptionInterface) {
            $headers = array_filter(
                $e->getHeaders(),
                fn (string $name): bool => in_array(strtolower($name), self::FORWARDED_HEADERS, true),
                ARRAY_FILTER_USE_KEY,
            );

            return match ($e->getStatusCode()) {
                401 => $this->error('Não autenticado.', 'unauthenticated', 401),
                403 => $this->error('Acesso não permitido.', 'forbidden', 403),
                404 => $this->error('Recurso não encontrado.', 'not_found', 404),
                405 => $this->error('Método não permitido.', 'method_not_allowed', 405, [], $headers),
                429 => $this->error('Muitas tentativas. Tente novamente mais tarde.', 'too_many_attempts', 429, [], $headers),
                default => $this->error('Erro interno do servidor.', 'server_error', 500),
            };
        }

        return $this->error('Erro interno do servidor.', 'server_error', 500);
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  array<string, mixed>  $headers
     */
    private function error(string $message, string $code, int $status, array $extra = [], array $headers = []): JsonResponse
    {
        return response()->json(['message' => $message, 'code' => $code] + $extra, $status, $headers);
    }
}
