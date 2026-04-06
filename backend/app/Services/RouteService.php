<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Route;
use Illuminate\Support\Facades\DB;

class RouteService
{
    /**
     * Create a new route with coordinates.
     *
     * @param array<string, mixed> $data
     */
    public function createRoute(array $data): Route
    {
        $coordinates = $data['coordinates'];
        $lineString = Route::coordinatesToLineString($coordinates);

        $routeId = DB::table('routes')->insertGetId([
            'name' => $data['name'],
            'path' => DB::raw("ST_GeomFromEWKT('{$lineString}')"),
            'is_active' => $data['is_active'] ?? false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Route::find($routeId);
    }

    /**
     * Update route coordinates.
     *
     * @param array<int, array{0: float, 1: float}> $coordinates
     */
    public function updateRouteCoordinates(Route $route, array $coordinates): Route
    {
        $lineString = Route::coordinatesToLineString($coordinates);

        DB::statement(
            "UPDATE routes SET path = ST_GeomFromEWKT(?), updated_at = NOW() WHERE id = ?",
            [$lineString, $route->id]
        );

        return $route->fresh();
    }

    /**
     * Get route coordinates as GeoJSON.
     *
     * @return array<string, mixed>
     */
    public function getRouteAsGeoJson(Route $route): array
    {
        $result = DB::selectOne(
            "SELECT ST_AsGeoJSON(path) as geojson FROM routes WHERE id = ?",
            [$route->id]
        );

        if (! $result || ! $result->geojson) {
            return [];
        }

        return json_decode($result->geojson, true);
    }

    /**
     * Calculate route length in meters.
     */
    public function getRouteLength(Route $route): float
    {
        $result = DB::selectOne(
            "SELECT ST_Length(path::geography) as length FROM routes WHERE id = ?",
            [$route->id]
        );

        return $result->length ?? 0.0;
    }
}
