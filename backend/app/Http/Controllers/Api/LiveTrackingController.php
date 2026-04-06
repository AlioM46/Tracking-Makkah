<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Events\DriverLocationUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Tracking\UpdateLocationRequest;
use App\Http\Resources\DriverLocationResource;
use App\Models\DriverLocation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class LiveTrackingController extends Controller
{
    /**
     * Update driver's current location.
     * POST /api/update-location
     */
    public function updateLocation(UpdateLocationRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->isDriver()) {
            return response()->json([
                'message' => 'فقط السائقين يمكنهم تحديث الموقع.',
            ], Response::HTTP_FORBIDDEN);
        }

        $validated = $request->validated();

        $driverLocation = DriverLocation::updateDriverLocation(
            $user->id,
            [$validated['lat'], $validated['lng']],
            $validated['speed'] ?? null,
            $validated['heading'] ?? null
        );

        // Update user's last location timestamp
        $user->update(['last_location_update' => now()]);

        // Cache the location for quick access (5 minutes TTL)
        $cacheKey = "driver_location:{$user->id}";
        Cache::put($cacheKey, [
            'driver_id' => $user->id,
            'driver_name' => $user->name,
            'bus_number' => $user->bus_number,
            'coordinates' => $driverLocation->coordinates,
            'speed' => $driverLocation->speed,
            'heading' => $driverLocation->heading,
            'updated_at' => now()->toISOString(),
        ], now()->addMinutes(5));

        // Broadcast the location update to admin-tracking channel
        event(new DriverLocationUpdated($user, $driverLocation));

        return response()->json([
            'message' => 'تم تحديث الموقع بنجاح.',
            'data' => new DriverLocationResource($driverLocation),
        ]);
    }

    /**
     * Get driver's current location.
     * GET /api/my-location
     */
    public function myLocation(Request $request): JsonResponse
    {
        $user = $request->user();

        $location = DriverLocation::where('user_id', $user->id)->first();

        if (! $location) {
            return response()->json([
                'message' => 'لا يوجد موقع مسجل.',
                'data' => null,
            ], Response::HTTP_NOT_FOUND);
        }

        return response()->json([
            'message' => 'تم جلب الموقع بنجاح.',
            'data' => new DriverLocationResource($location),
        ]);
    }

    /**
     * Mark driver as offline.
     * POST /api/go-offline
     */
    public function goOffline(Request $request): JsonResponse
    {
        $user = $request->user();

        $location = DriverLocation::where('user_id', $user->id)->first();

        if ($location) {
            $location->markOffline();

            // Remove from cache
            Cache::forget("driver_location:{$user->id}");

            // Broadcast offline status
            event(new DriverLocationUpdated($user, $location->fresh()));
        }

        return response()->json([
            'message' => 'تم تسجيل الخروج من التتبع.',
        ]);
    }

    /**
     * Mark driver as online.
     * POST /api/go-online
     */
    public function goOnline(Request $request): JsonResponse
    {
        $user = $request->user();

        $location = DriverLocation::where('user_id', $user->id)->first();

        if ($location) {
            $location->markOnline();

            // Broadcast online status
            event(new DriverLocationUpdated($user, $location->fresh()));
        }

        return response()->json([
            'message' => 'تم تسجيل الدخول للتتبع.',
        ]);
    }
}
