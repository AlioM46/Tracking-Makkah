<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\DriverLocation;
use App\Models\MovementLog;
use App\Models\Route;
use App\Models\RouteSession;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class MockDataSeeder extends Seeder
{
    /**
     * Seed realistic mock data for admin dashboard and API testing.
     */
    public function run(): void
    {
        DB::transaction(function () {
            $admin = User::updateOrCreate(
                ['email' => 'admin@example.com'],
                [
                    'name' => 'System Admin',
                    'password' => Hash::make('password'),
                    'role' => 'admin',
                    'bus_number' => null,
                    'email_verified_at' => now(),
                ]
            );

            $drivers = collect(range(1, 8))->map(function (int $index) {
                return User::updateOrCreate(
                    ['email' => "driver{$index}@example.com"],
                    [
                        'name' => "Driver {$index}",
                        'password' => Hash::make('password'),
                        'role' => 'driver',
                        'bus_number' => sprintf('BUS-%03d', 100 + $index),
                        'email_verified_at' => now(),
                        'fcm_token' => "mock-fcm-token-driver-{$index}",
                        'fcm_token_updated_at' => now(),
                    ]
                );
            });

            $routeDefinitions = [
                [
                    'name' => 'Mina Circular',
                    'is_active' => true,
                    'coordinates' => [
                        [21.4222, 39.8938],
                        [21.4255, 39.9012],
                        [21.4284, 39.9059],
                        [21.4310, 39.8998],
                    ],
                ],
                [
                    'name' => 'Arafat Main',
                    'is_active' => false,
                    'coordinates' => [
                        [21.3511, 39.9849],
                        [21.3568, 39.9934],
                        [21.3632, 39.9988],
                    ],
                ],
                [
                    'name' => 'Muzdalifah East',
                    'is_active' => false,
                    'coordinates' => [
                        [21.3916, 39.9152],
                        [21.3960, 39.9211],
                        [21.4014, 39.9270],
                        [21.4062, 39.9304],
                    ],
                ],
                [
                    'name' => 'Jamarat Connector',
                    'is_active' => false,
                    'coordinates' => [
                        [21.4241, 39.8877],
                        [21.4266, 39.8925],
                        [21.4297, 39.8968],
                    ],
                ],
            ];

            $routes = collect($routeDefinitions)->map(function (array $definition) {
                $existing = Route::where('name', $definition['name'])->first();

                if ($existing) {
                    $existing->update(['is_active' => $definition['is_active']]);
                    $existing->setCoordinates($definition['coordinates']);

                    return $existing->fresh();
                }

                return Route::createWithCoordinates(
                    [
                        'name' => $definition['name'],
                        'is_active' => $definition['is_active'],
                    ],
                    $definition['coordinates']
                );
            });

            $activeRoute = $routes->firstWhere('is_active', true);

            $drivers->each(function (User $driver, int $index) use ($routes, $activeRoute) {
                $route = $routes[$index % $routes->count()];
                $basePoint = $route->coordinates[0] ?? ['lat' => 21.4222, 'lng' => 39.8938];

                $latOffset = ($index % 3) * 0.0009;
                $lngOffset = ($index % 4) * 0.0011;
                $lat = (float) $basePoint['lat'] + $latOffset;
                $lng = (float) $basePoint['lng'] + $lngOffset;
                $speed = (float) mt_rand(25, 60);
                $heading = (float) mt_rand(10, 350);
                $isOnline = $index < 5;

                $driverLocation = DriverLocation::updateDriverLocation(
                    $driver->id,
                    [$lat, $lng],
                    $speed,
                    $heading
                );

                if (! $isOnline) {
                    $driverLocation->markOffline();
                }

                $driver->update([
                    'last_location_update' => $isOnline ? now() : now()->subMinutes(20),
                ]);

                // Create movement logs around the active route to support stats/reporting.
                foreach (range(1, 6) as $logIndex) {
                    $logLat = $lat + ($logIndex * 0.0002);
                    $logLng = $lng + ($logIndex * 0.0002);

                    MovementLog::logMovement(
                        $driver->id,
                        $activeRoute?->id,
                        [$logLat, $logLng],
                        (float) mt_rand(20, 65),
                        (float) mt_rand(0, 359)
                    );
                }

                $startedAt = now()->subHours(mt_rand(2, 20));
                $endedAt = (clone $startedAt)->addMinutes(mt_rand(25, 90));
                $status = $isOnline ? 'in_progress' : 'completed';

                $session = RouteSession::create([
                    'user_id' => $driver->id,
                    'route_id' => $activeRoute?->id ?? $route->id,
                    'started_at' => $startedAt,
                    'ended_at' => $status === 'completed' ? $endedAt : null,
                    'status' => $status,
                ]);

                if ($status === 'completed') {
                    $session->calculateMetrics();
                }
            });

            // Keep admin easy to identify in logs.
            $admin->update(['fcm_token' => 'mock-fcm-token-admin']);
        });
    }
}
