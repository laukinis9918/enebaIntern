<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\HealthCheckService;
use Illuminate\Http\JsonResponse;

class HealthController extends Controller
{
    public function __invoke(HealthCheckService $health): JsonResponse
    {
        $databaseIsReachable = $health->databaseIsReachable();

        return response()->json([
            'status' => $databaseIsReachable ? 'ok' : 'unavailable',
            'checks' => [
                'database' => $databaseIsReachable ? 'ok' : 'unavailable',
            ],
        ], $databaseIsReachable ? 200 : 503);
    }
}
