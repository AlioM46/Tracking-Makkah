<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DriverLocationResource;
use App\Models\DriverLocation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdminTrackingController extends Controller
{
    /**
     * Get all active drivers with their last known coordinates.
     * GET /api/admin/live-drivers
     */
    public function liveDrivers(): JsonResponse
    {
        $onlineLocations = DriverLocation::getOnlineDrivers();

        $drivers = $onlineLocations->map(function ($location) {
            return [
                'driver_id' => $location->user_id,
                'driver_name' => $location->user->name,
                'email' => $location->user->email,
                'bus_number' => $location->user->bus_number,
                'coordinates' => $location->coordinates,
                'speed' => $location->speed,
                'heading' => $location->heading,
                'is_online' => $location->is_online,
                'last_update' => $location->updated_at?->toISOString(),
            ];
        });

        return response()->json([
            'message' => 'تم جلب السائقين النشطين بنجاح.',
            'data' => [
                'total_online' => $drivers->count(),
                'drivers' => $drivers,
            ],
        ]);
    }

    /**
     * Get a specific driver's location.
     * GET /api/admin/driver/{id}/location
     */
    public function driverLocation(int $id): JsonResponse
    {
        $driver = User::where('role', 'driver')->find($id);

        if (! $driver) {
            return response()->json([
                'message' => 'السائق غير موجود.',
            ], 404);
        }

        // Try cache first
        $cacheKey = "driver_location:{$id}";
        $cachedLocation = Cache::get($cacheKey);

        if ($cachedLocation) {
            return response()->json([
                'message' => 'تم جلب موقع السائق بنجاح.',
                'data' => $cachedLocation,
                'source' => 'cache',
            ]);
        }

        // Fallback to database
        $location = DriverLocation::where('user_id', $id)->first();

        if (! $location) {
            return response()->json([
                'message' => 'لا يوجد موقع مسجل لهذا السائق.',
                'data' => null,
            ], 404);
        }

        return response()->json([
            'message' => 'تم جلب موقع السائق بنجاح.',
            'data' => new DriverLocationResource($location),
            'source' => 'database',
        ]);
    }

    /**
     * Get tracking statistics.
     * GET /api/admin/tracking-stats
     */
    public function trackingStats(): JsonResponse
    {
        $totalDrivers = User::where('role', 'driver')->count();
        $onlineDrivers = DriverLocation::where('is_online', true)
            ->where('updated_at', '>=', now()->subMinutes(5))
            ->count();
        $offlineDrivers = $totalDrivers - $onlineDrivers;

        $driversWithFcm = User::where('role', 'driver')
            ->whereNotNull('fcm_token')
            ->count();

        return response()->json([
            'message' => 'تم جلب إحصائيات التتبع بنجاح.',
            'data' => [
                'total_drivers' => $totalDrivers,
                'online_drivers' => $onlineDrivers,
                'offline_drivers' => $offlineDrivers,
                'drivers_with_notifications' => $driversWithFcm,
                'online_percentage' => $totalDrivers > 0 
                    ? round(($onlineDrivers / $totalDrivers) * 100, 2) 
                    : 0,
            ],
        ]);
    }

    /**
     * Get FCM token status for all drivers.
     * GET /api/admin/fcm-status
     */
    public function fcmStatus(): JsonResponse
    {
        $drivers = User::query()
            ->where('role', 'driver')
            ->orderBy('id')
            ->get([
                'id',
                'name',
                'email',
                'bus_number',
                'fcm_token',
                'fcm_token_updated_at',
                'last_location_update',
                'updated_at',
            ])
            ->map(function (User $driver) {
                $hasToken = ! empty($driver->fcm_token);
                $updatedAt = $driver->fcm_token_updated_at ?? $driver->updated_at;
                $isStale = $hasToken && $updatedAt && $updatedAt->lt(now()->subDays(30));

                return [
                    'driver_id' => $driver->id,
                    'driver_name' => $driver->name,
                    'email' => $driver->email,
                    'bus_number' => $driver->bus_number,
                    'has_fcm_token' => $hasToken,
                    'token_status' => $hasToken ? ($isStale ? 'stale' : 'active') : 'missing',
                    'fcm_token_updated_at' => $driver->fcm_token_updated_at?->toISOString(),
                    'last_location_update' => $driver->last_location_update?->toISOString(),
                ];
            })
            ->values();

        return response()->json([
            'message' => 'تم جلب حالة FCM للسائقين بنجاح.',
            'data' => [
                'drivers' => $drivers,
                'summary' => [
                    'total' => $drivers->count(),
                    'active' => $drivers->where('token_status', 'active')->count(),
                    'stale' => $drivers->where('token_status', 'stale')->count(),
                    'missing' => $drivers->where('token_status', 'missing')->count(),
                ],
            ],
        ]);
    }

    /**
     * Get system health for dashboard.
     * GET /api/admin/health
     */
    public function health(): JsonResponse
    {
        $dbOk = false;
        try {
            DB::select('SELECT 1');
            $dbOk = true;
        } catch (\Throwable) {
            $dbOk = false;
        }

        $firebaseConfigured = ! empty((string) config('firebase.projects.app.credentials.file'));

        return response()->json([
            'message' => 'تم جلب حالة النظام بنجاح.',
            'data' => [
                'database' => $dbOk ? 'ok' : 'down',
                'firebase' => $firebaseConfigured ? 'configured' : 'missing_credentials',
                'queue_connection' => (string) config('queue.default'),
                'broadcast_connection' => (string) config('broadcasting.default'),
                'app_env' => (string) config('app.env'),
                'app_debug' => (bool) config('app.debug'),
                'server_time' => now()->toISOString(),
            ],
        ]);
    }
}
