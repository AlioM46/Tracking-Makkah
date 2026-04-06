<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Events\RouteUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Route\StoreRouteRequest;
use App\Http\Resources\RouteResource;
use App\Models\Route;
use App\Services\RouteService;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class RouteController extends Controller
{
    public function __construct(
        private readonly RouteService $routeService
    ) {}

    /**
     * Store a new route.
     */
    public function store(StoreRouteRequest $request): JsonResponse
    {
        $route = $this->routeService->createRoute(
            $request->validated()
        );

        event(new RouteUpdated($route));

        return response()->json([
            'message' => 'Route created successfully.',
            'data' => new RouteResource($route),
        ], Response::HTTP_CREATED);
    }

    /**
     * Get the latest active route.
     */
    public function active(): JsonResponse
    {
        $route = Route::getLatestActive();

        if (! $route) {
            return response()->json([
                'message' => 'No active route found.',
                'data' => null,
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'message' => 'Active route retrieved successfully.',
            'data' => new RouteResource($route),
        ]);
    }

    /**
     * Get all routes.
     */
    public function index(): JsonResponse
    {
        $routes = Route::latest()->get();

        return response()->json([
            'message' => 'Routes retrieved successfully.',
            'data' => RouteResource::collection($routes),
        ]);
    }

    /**
     * Get a specific route.
     */
    public function show(Route $route): JsonResponse
    {
        return response()->json([
            'message' => 'Route retrieved successfully.',
            'data' => new RouteResource($route),
        ]);
    }

    /**
     * Toggle route active status.
     */
    public function toggleActive(Route $route): JsonResponse
    {
        $route->update(['is_active' => ! $route->is_active]);

        event(new RouteUpdated($route));

        return response()->json([
            'message' => 'Route status updated successfully.',
            'data' => new RouteResource($route),
        ]);
    }

    /**
     * Delete a route.
     */
    public function destroy(Route $route): JsonResponse
    {
        $route->delete();

        return response()->json([
            'message' => 'Route deleted successfully.',
        ]);
    }
}
