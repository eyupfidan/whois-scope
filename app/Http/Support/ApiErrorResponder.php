<?php

namespace App\Http\Support;

use App\Domain\Whois\Exceptions\UserFacingException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

class ApiErrorResponder
{
    public static function fromException(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        if ($exception instanceof UserFacingException) {
            return response()->json([
                'message' => $exception->userMessage(),
                'code' => $exception->errorCode(),
            ], self::statusCode($exception));
        }

        if ($exception instanceof ValidationException) {
            return null;
        }

        // Always a short JSON body for HTTP errors (404, 405, …), never a stack trace,
        // even when APP_DEBUG is accidentally left on in production.
        if ($exception instanceof HttpException) {
            $status = $exception->getStatusCode();

            return response()->json([
                'message' => match ($status) {
                    404 => 'Not found. See /api/v1 for the list of endpoints.',
                    405 => 'Method not allowed for this endpoint.',
                    429 => 'Too many requests. Please wait a moment before trying again.',
                    default => 'The request could not be completed.',
                },
                'code' => match ($status) {
                    404 => 'not_found',
                    405 => 'method_not_allowed',
                    429 => 'rate_limited',
                    default => 'http_error',
                },
            ], $status, $exception->getHeaders());
        }

        Log::error($exception->getMessage(), [
            'exception' => $exception,
            'url' => $request->fullUrl(),
        ]);

        return response()->json([
            'message' => 'Something went wrong on our end. Please try again in a moment.',
            'code' => 'server_error',
        ], 500);
    }

    private static function statusCode(Throwable $exception): int
    {
        $code = $exception->getCode();

        if ($code >= 400 && $code < 600) {
            return $code;
        }

        return 500;
    }
}
