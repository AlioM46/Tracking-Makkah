<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RouteSession;
use App\Services\ReportingService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ReportingController extends Controller
{
    public function __construct(
        private readonly ReportingService $reportingService
    ) {}

    /**
     * Get bus performance report for a specific session.
     * GET /api/reports/bus-performance
     */
    public function busPerformance(Request $request): JsonResponse
    {
        $request->validate([
            'session_id' => ['sometimes', 'integer', 'exists:route_sessions,id'],
            'driver_id' => ['sometimes', 'integer', 'exists:users,id'],
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date'],
        ]);

        // If session_id is provided, return single session report
        if ($request->has('session_id')) {
            $session = RouteSession::with(['user', 'route'])->find($request->session_id);

            if (! $session) {
                return response()->json([
                    'message' => 'الجلسة غير موجودة.',
                ], Response::HTTP_NOT_FOUND);
            }

            return response()->json([
                'message' => 'تم جلب تقرير الأداء بنجاح.',
                'data' => $this->reportingService->getBusPerformance($session),
            ]);
        }

        // If driver_id is provided, return driver performance over date range
        if ($request->has('driver_id')) {
            $startDate = $request->input('start_date', Carbon::today()->toDateString());
            $endDate = $request->input('end_date', Carbon::today()->toDateString());

            return response()->json([
                'message' => 'تم جلب تقرير أداء السائق بنجاح.',
                'data' => $this->reportingService->getDriverPerformance(
                    $request->driver_id,
                    $startDate,
                    $endDate
                ),
            ]);
        }

        // Default: Return today's summary
        $date = $request->input('date', Carbon::today()->toDateString());

        return response()->json([
            'message' => 'تم جلب التقرير اليومي بنجاح.',
            'data' => $this->reportingService->getDailyReport($date),
        ]);
    }

    /**
     * Get daily report for all drivers.
     * GET /api/reports/daily
     */
    public function dailyReport(Request $request): JsonResponse
    {
        $request->validate([
            'date' => ['sometimes', 'date'],
        ]);

        $date = $request->input('date', Carbon::today()->toDateString());

        return response()->json([
            'message' => 'تم جلب التقرير اليومي بنجاح.',
            'data' => $this->reportingService->getDailyReport($date),
        ]);
    }

    /**
     * Get driver performance report.
     * GET /api/reports/driver/{id}
     */
    public function driverReport(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date'],
        ]);

        $startDate = $request->input('start_date', Carbon::today()->subDays(7)->toDateString());
        $endDate = $request->input('end_date', Carbon::today()->toDateString());

        return response()->json([
            'message' => 'تم جلب تقرير السائق بنجاح.',
            'data' => $this->reportingService->getDriverPerformance($id, $startDate, $endDate),
        ]);
    }

    /**
     * Get route efficiency report.
     * GET /api/reports/route/{id}/efficiency
     */
    public function routeEfficiency(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date'],
        ]);

        $startDate = $request->input('start_date', Carbon::today()->subDays(30)->toDateString());
        $endDate = $request->input('end_date', Carbon::today()->toDateString());

        return response()->json([
            'message' => 'تم جلب تقرير كفاءة المسار بنجاح.',
            'data' => $this->reportingService->getRouteEfficiency($id, $startDate, $endDate),
        ]);
    }

    /**
     * Get summary statistics.
     * GET /api/reports/summary
     */
    public function summary(Request $request): JsonResponse
    {
        $request->validate([
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date'],
        ]);

        $startDate = $request->input('start_date', Carbon::today()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', Carbon::today()->toDateString());

        $sessions = RouteSession::completed()
            ->forDateRange($startDate, $endDate)
            ->get();

        $totalDistance = $sessions->sum('total_distance_meters');
        $totalDuration = $sessions->sum('total_duration_seconds');
        $totalAlerts = $sessions->sum('off_track_count');

        return response()->json([
            'message' => 'تم جلب الإحصائيات بنجاح.',
            'data' => [
                'period' => [
                    'start' => $startDate,
                    'end' => $endDate,
                ],
                'statistics' => [
                    'total_trips' => [
                        'label' => 'إجمالي الرحلات',
                        'value' => $sessions->count(),
                    ],
                    'total_distance' => [
                        'label' => 'إجمالي المسافة',
                        'value' => number_format($totalDistance / 1000, 2) . ' كم',
                        'km' => round($totalDistance / 1000, 2),
                    ],
                    'total_duration' => [
                        'label' => 'إجمالي وقت التشغيل',
                        'value' => $this->formatDuration($totalDuration),
                        'hours' => round($totalDuration / 3600, 2),
                    ],
                    'average_speed' => [
                        'label' => 'متوسط السرعة',
                        'value' => round($sessions->avg('average_speed') ?? 0, 2) . ' كم/س',
                    ],
                    'total_alerts' => [
                        'label' => 'إجمالي التنبيهات',
                        'value' => $totalAlerts,
                    ],
                    'active_drivers' => [
                        'label' => 'السائقين النشطين',
                        'value' => $sessions->unique('user_id')->count(),
                    ],
                ],
            ],
        ]);
    }

    /**
     * Format duration in seconds to human readable format.
     */
    private function formatDuration(int $seconds): string
    {
        $hours = floor($seconds / 3600);
        $minutes = floor(($seconds % 3600) / 60);

        return sprintf('%d ساعة %d دقيقة', $hours, $minutes);
    }
}
