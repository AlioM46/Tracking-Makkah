<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\MovementLog;
use App\Models\Route;
use App\Models\RouteSession;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ReportingService
{
    /**
     * Get bus performance report for a specific session.
     *
     * @return array<string, mixed>
     */
    public function getBusPerformance(RouteSession $session): array
    {
        return [
            'session_id' => $session->id,
            'driver' => [
                'id' => $session->user_id,
                'name' => $session->user->name,
                'bus_number' => $session->user->bus_number,
            ],
            'route' => [
                'id' => $session->route_id,
                'name' => $session->route->name,
            ],
            'metrics' => [
                'time_taken' => [
                    'label' => 'الوقت المستغرق',
                    'value' => $session->formatted_duration,
                    'seconds' => $session->total_duration_seconds,
                ],
                'distance_traveled' => [
                    'label' => 'المسافة المقطوعة',
                    'value' => $session->formatted_distance,
                    'meters' => $session->total_distance_meters,
                ],
                'average_speed' => [
                    'label' => 'متوسط السرعة',
                    'value' => $session->average_speed . ' كم/س',
                    'kmh' => $session->average_speed,
                ],
                'alert_count' => [
                    'label' => 'عدد التنبيهات',
                    'value' => $session->off_track_count,
                ],
            ],
            'started_at' => $session->started_at->toISOString(),
            'ended_at' => $session->ended_at?->toISOString(),
            'status' => $session->status,
        ];
    }

    /**
     * Get performance report for a driver over a date range.
     *
     * @return array<string, mixed>
     */
    public function getDriverPerformance(
        int $userId,
        string $startDate,
        string $endDate
    ): array {
        $sessions = RouteSession::with(['user', 'route'])
            ->where('user_id', $userId)
            ->completed()
            ->forDateRange($startDate, $endDate)
            ->get();

        $user = User::find($userId);

        $totalDistance = $sessions->sum('total_distance_meters');
        $totalDuration = $sessions->sum('total_duration_seconds');
        $totalAlerts = $sessions->sum('off_track_count');
        $avgSpeed = $sessions->avg('average_speed') ?? 0;

        return [
            'driver' => [
                'id' => $user->id,
                'name' => $user->name,
                'bus_number' => $user->bus_number,
            ],
            'period' => [
                'start' => $startDate,
                'end' => $endDate,
            ],
            'summary' => [
                'total_trips' => [
                    'label' => 'عدد الرحلات',
                    'value' => $sessions->count(),
                ],
                'total_distance' => [
                    'label' => 'إجمالي المسافة',
                    'value' => number_format($totalDistance / 1000, 2) . ' كم',
                    'meters' => $totalDistance,
                ],
                'total_duration' => [
                    'label' => 'إجمالي الوقت',
                    'value' => $this->formatDuration($totalDuration),
                    'seconds' => $totalDuration,
                ],
                'average_speed' => [
                    'label' => 'متوسط السرعة',
                    'value' => round($avgSpeed, 2) . ' كم/س',
                    'kmh' => round($avgSpeed, 2),
                ],
                'total_alerts' => [
                    'label' => 'إجمالي التنبيهات',
                    'value' => $totalAlerts,
                ],
            ],
            'sessions' => $sessions->map(fn ($s) => $this->getBusPerformance($s)),
        ];
    }

    /**
     * Get daily report for all drivers.
     *
     * @return array<string, mixed>
     */
    public function getDailyReport(string $date): array
    {
        $startOfDay = Carbon::parse($date)->startOfDay();
        $endOfDay = Carbon::parse($date)->endOfDay();

        $sessions = RouteSession::with(['user', 'route'])
            ->completed()
            ->forDateRange($startOfDay, $endOfDay)
            ->get();

        $groupedByDriver = $sessions->groupBy('user_id');

        $drivers = $groupedByDriver->map(function ($driverSessions) {
            $user = $driverSessions->first()->user;
            $totalDistance = $driverSessions->sum('total_distance_meters');
            $totalDuration = $driverSessions->sum('total_duration_seconds');
            $totalAlerts = $driverSessions->sum('off_track_count');

            return [
                'driver_id' => $user->id,
                'driver_name' => $user->name,
                'bus_number' => $user->bus_number,
                'trips_count' => $driverSessions->count(),
                'total_distance_km' => round($totalDistance / 1000, 2),
                'total_duration' => $this->formatDuration($totalDuration),
                'off_track_count' => $totalAlerts,
                'status' => $totalAlerts > 5 ? 'تحذير' : 'جيد',
            ];
        })->values();

        return [
            'date' => $date,
            'summary' => [
                'total_drivers' => $drivers->count(),
                'total_trips' => $sessions->count(),
                'total_distance_km' => round($sessions->sum('total_distance_meters') / 1000, 2),
                'total_alerts' => $sessions->sum('off_track_count'),
            ],
            'drivers' => $drivers,
        ];
    }

    /**
     * Get route efficiency report.
     *
     * @return array<string, mixed>
     */
    public function getRouteEfficiency(int $routeId, string $startDate, string $endDate): array
    {
        $route = Route::find($routeId);

        if (! $route) {
            return ['error' => 'المسار غير موجود'];
        }

        // Get expected route length
        $routeLength = DB::selectOne(
            "SELECT ST_Length(path::geography) as length FROM routes WHERE id = ?",
            [$routeId]
        );

        $expectedLength = $routeLength->length ?? 0;

        $sessions = RouteSession::with('user')
            ->where('route_id', $routeId)
            ->completed()
            ->forDateRange($startDate, $endDate)
            ->get();

        $avgActualDistance = $sessions->avg('total_distance_meters') ?? 0;
        $avgDuration = $sessions->avg('total_duration_seconds') ?? 0;
        $avgSpeed = $sessions->avg('average_speed') ?? 0;
        $avgAlerts = $sessions->avg('off_track_count') ?? 0;

        $efficiency = $expectedLength > 0 
            ? min(100, ($expectedLength / max($avgActualDistance, 1)) * 100) 
            : 0;

        return [
            'route' => [
                'id' => $route->id,
                'name' => $route->name,
                'expected_length_km' => round($expectedLength / 1000, 2),
            ],
            'period' => [
                'start' => $startDate,
                'end' => $endDate,
            ],
            'statistics' => [
                'total_trips' => $sessions->count(),
                'average_distance_km' => round($avgActualDistance / 1000, 2),
                'average_duration' => $this->formatDuration((int) $avgDuration),
                'average_speed_kmh' => round($avgSpeed, 2),
                'average_alerts' => round($avgAlerts, 1),
                'efficiency_percentage' => round($efficiency, 1),
            ],
        ];
    }

    /**
     * Generate export data for daily report.
     *
     * @return array<int, array<string, mixed>>
     */
    public function generateExportData(string $date): array
    {
        $startOfDay = Carbon::parse($date)->startOfDay();
        $endOfDay = Carbon::parse($date)->endOfDay();

        $sessions = RouteSession::with(['user', 'route'])
            ->completed()
            ->forDateRange($startOfDay, $endOfDay)
            ->orderBy('started_at')
            ->get();

        return $sessions->map(function ($session) {
            return [
                'اسم السائق' => $session->user->name,
                'رقم الباص' => $session->user->bus_number ?? '-',
                'المسار' => $session->route->name,
                'وقت البداية' => $session->started_at->format('H:i:s'),
                'وقت الوصول' => $session->ended_at?->format('H:i:s') ?? '-',
                'المدة' => $session->formatted_duration,
                'المسافة (كم)' => round($session->total_distance_meters / 1000, 2),
                'متوسط السرعة (كم/س)' => $session->average_speed,
                'عدد التنبيهات' => $session->off_track_count,
                'الحالة' => $session->off_track_count > 5 ? 'تحذير' : 'جيد',
            ];
        })->toArray();
    }

    /**
     * Format duration in seconds to human readable format.
     */
    private function formatDuration(int $seconds): string
    {
        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);
        $secs = $seconds % 60;

        if ($hours > 0) {
            return sprintf('%d س %d د', $hours, $minutes);
        }

        return sprintf('%d د %d ث', $minutes, $secs);
    }
}
