<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AdminTrackingController;
use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\LiveTrackingController;
use App\Http\Controllers\Api\RouteController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

// Public authentication routes



Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register'])->name('auth.register');
    Route::post('/login', [AuthController::class, 'login'])->name('auth.login');
});

// Protected routes (require authentication)
Route::middleware('auth:sanctum')->group(function () {
    // Auth routes
    Route::prefix('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('/logout-all', [AuthController::class, 'logoutAll'])->name('auth.logout-all');
        Route::get('/profile', [AuthController::class, 'profile'])->name('auth.profile');
        Route::put('/profile', [AuthController::class, 'updateProfile'])->name('auth.update-profile');
        Route::put('/password', [AuthController::class, 'updatePassword'])->name('auth.update-password');
    });

    // Admin only routes
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('/dashboard', function () {
            return response()->json([
                'message' => 'Welcome to admin dashboard.',
                'data' => [
                    'stats' => [
                        'total_users' => \App\Models\User::count(),
                        'total_drivers' => \App\Models\User::where('role', 'driver')->count(),
                        'total_admins' => \App\Models\User::where('role', 'admin')->count(),
                    ],
                ],
            ]);
        })->name('admin.dashboard');
    });

    // Driver only routes
    Route::middleware('role:driver')->prefix('driver')->group(function () {
        Route::get('/dashboard', function () {
            $user = request()->user();

            return response()->json([
                'message' => 'Welcome to driver dashboard.',
                'data' => [
                    'driver' => [
                        'name' => $user->name,
                        'bus_number' => $user->bus_number,
                    ],
                ],
            ]);
        })->name('driver.dashboard');
    });

    // Routes accessible by both admin and driver
    Route::middleware('role:admin,driver')->group(function () {
        Route::get('/shared/info', function () {
            return response()->json([
                'message' => 'This route is accessible by both admin and driver.',
            ]);
        })->name('shared.info');
    });

    // Route management (admin only)
    Route::middleware('role:admin')->prefix('routes')->group(function () {
        Route::get('/', [RouteController::class, 'index'])->name('routes.index');
        Route::post('/', [RouteController::class, 'store'])->name('routes.store');
        Route::get('/{route}', [RouteController::class, 'show'])->whereNumber('route')->name('routes.show');
        Route::post('/{route}/toggle-active', [RouteController::class, 'toggleActive'])->whereNumber('route')->name('routes.toggle-active');
        Route::delete('/{route}', [RouteController::class, 'destroy'])->whereNumber('route')->name('routes.destroy');
    });

    // Active route (accessible by all authenticated users)
    Route::get('/routes/active', [RouteController::class, 'active'])->name('routes.active');

    // FCM Token management
    Route::put('/auth/fcm-token', [AuthController::class, 'updateFcmToken'])->name('auth.update-fcm-token');

    // Live Tracking - Driver routes
    Route::middleware('role:driver')->group(function () {
        Route::post('/update-location', [LiveTrackingController::class, 'updateLocation'])->name('tracking.update-location');
        Route::get('/my-location', [LiveTrackingController::class, 'myLocation'])->name('tracking.my-location');
        Route::post('/go-offline', [LiveTrackingController::class, 'goOffline'])->name('tracking.go-offline');
        Route::post('/go-online', [LiveTrackingController::class, 'goOnline'])->name('tracking.go-online');
    });

    // Alert routes (admin only)
    Route::middleware('role:admin')->group(function () {
        Route::post('/send-alert', [AlertController::class, 'sendAlert'])->name('alert.send');
        Route::post('/send-route-alert', [AlertController::class, 'sendRouteAlert'])->name('alert.send-route');
        Route::post('/send-map-update', [AlertController::class, 'sendMapUpdate'])->name('alert.send-map-update');
        Route::get('/admin/notification-logs', [AlertController::class, 'logs'])->name('admin.notification-logs');
        Route::post('/admin/notification-logs/{log}/retry', [AlertController::class, 'retry'])->whereNumber('log')->name('admin.notification-logs.retry');
    });

    // Admin Tracking routes
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('/live-drivers', [AdminTrackingController::class, 'liveDrivers'])->name('admin.live-drivers');
        Route::get('/driver/{id}/location', [AdminTrackingController::class, 'driverLocation'])->name('admin.driver-location');
        Route::get('/tracking-stats', [AdminTrackingController::class, 'trackingStats'])->name('admin.tracking-stats');
        Route::get('/fcm-status', [AdminTrackingController::class, 'fcmStatus'])->name('admin.fcm-status');
        Route::get('/health', [AdminTrackingController::class, 'health'])->name('admin.health');
    });
});
