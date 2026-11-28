<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Support\PublicApiConfig;
use Illuminate\Http\JsonResponse;

/**
 * GET /api/v1 — what the API offers, so the base URL is not a dead end.
 */
class ApiIndexController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'name' => config('app.name', 'WhoisScope'),
            'base_url' => url('/api/v1'),
            'docs' => url('/en/docs'),
            'rate_limits' => 'Requests per minute, per IP address. Endpoints marked shared_limit share one budget.',
            ...PublicApiConfig::toArray(),
        ]);
    }
}
