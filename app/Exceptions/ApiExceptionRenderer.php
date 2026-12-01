<?php

namespace App\Exceptions;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * One error shape for the whole API, with no internal details.
 */
class ApiExceptionRenderer
{
    private const MESSAGES = [
        403 => 'This action is not allowed.',
        404 => 'Resource not found.',
        405 => 'Method not allowed.',
        429 => 'Too many requests.',
        503 => 'Service unavailable.',
    ];

    public function __invoke(Throwable $exception): ?JsonResponse
    {
        return match (true) {
            $exception instanceof HttpResponseException => null,
            $exception instanceof ValidationException => $this->error(
                422, 'validation_failed', 'The given data was invalid.', $exception->errors(),
            ),
            $exception instanceof AuthenticationException => $this->error(401, 'unauthenticated', 'Unauthenticated.'),
            $exception instanceof HttpExceptionInterface => $this->http($exception),
            // Keep the detailed error page for local debugging only.
            config('app.debug') => null,
            default => $this->error(500, 'server_error', 'Something went wrong.'),
        };
    }

    private function http(HttpExceptionInterface $exception): JsonResponse
    {
        $status = $exception->getStatusCode();

        $code = match ($status) {
            400 => 'bad_request',
            403 => 'forbidden',
            404 => 'not_found',
            405 => 'method_not_allowed',
            409 => 'conflict',
            429 => 'too_many_requests',
            default => 'http_error',
        };

        // Only messages written by this application are passed through.
        $message = self::MESSAGES[$status]
            ?? (in_array($status, [400, 409], true) ? $exception->getMessage() : 'The request could not be processed.');

        return $this->error($status, $code, $message)->withHeaders($exception->getHeaders());
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function error(int $status, string $code, string $message, array $details = []): JsonResponse
    {
        return response()->json([
            'error' => array_filter(compact('code', 'message', 'details')),
        ], $status);
    }
}
