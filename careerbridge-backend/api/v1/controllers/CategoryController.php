<?php
/**
 * CareerBridge - Public Category Controller
 * Handles GET /categories.
 */

declare(strict_types=1);

namespace CareerBridge\Controllers;

use CareerBridge\Responses\JsonResponse;
use CareerBridge\Services\CategoryService;
use Throwable;

final class CategoryController
{
    public function index(): never
    {
        try {
            $service = new CategoryService();
            $categories = $service->getActiveCategories();
        } catch (Throwable $e) {
            cb_log_error('category_controller', 'GET /categories failed', ['error' => $e->getMessage()]);
            JsonResponse::error('Unable to retrieve categories at this time', 503);
        }

        JsonResponse::list($categories, 'Categories retrieved successfully');
    }
}
