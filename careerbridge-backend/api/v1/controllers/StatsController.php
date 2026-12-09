<?php
/**
 * CareerBridge - Public Platform Statistics Controller
 * Handles GET /stats without exposing internal database errors.
 */

declare(strict_types=1);

namespace CareerBridge\Controllers;

use CareerBridge\Responses\JsonResponse;
use CareerBridge\Services\StatsService;
use Throwable;

final class StatsController
{
    public function index(): never
    {
        try {
            $service = new StatsService();
            $stats = $service->getPublicStats();
        } catch (Throwable $e) {
            cb_log_error('stats_controller', 'Public stats endpoint failed', [
                'error' => $e->getMessage(),
            ]);
            JsonResponse::error('Unable to retrieve platform statistics at this time', 503);
        }

        JsonResponse::success($stats, 'Platform statistics retrieved successfully');
    }
}
