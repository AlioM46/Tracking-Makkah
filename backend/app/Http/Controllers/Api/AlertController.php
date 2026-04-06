<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Alert\SendAlertRequest;
use App\Models\NotificationLog;
use App\Services\FCMNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AlertController extends Controller
{
    public function __construct(
        private readonly FCMNotificationService $fcmService
    ) {}

    /**
     * Send alert notification to all drivers.
     * POST /api/send-alert
     */
    public function sendAlert(SendAlertRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $title = $validated['title'] ?? FCMNotificationService::TITLE_GENERAL_ALERT;
        $message = $validated['message'];
        $data = $validated['data'] ?? [];
        $driverIds = $validated['driver_ids'] ?? [];

        $result = empty($driverIds)
            ? $this->fcmService->sendToAllDrivers($title, $message, $data)
            : $this->fcmService->sendToDriversByIds($driverIds, $title, $message, $data);

        $this->storeLog($request, [
            'type' => 'general',
            'title' => $title,
            'message' => $message,
            'payload' => $data,
            'target_scope' => empty($driverIds) ? 'all_drivers' : 'selected_drivers',
            'target_driver_ids' => $driverIds,
            'total_drivers' => $result['total'],
            'success_count' => $result['success'],
            'failure_count' => $result['failure'],
        ]);

        return response()->json([
            'message' => 'تم إرسال التنبيه بنجاح.',
            'data' => [
                'total_drivers' => $result['total'],
                'success_count' => $result['success'],
                'failure_count' => $result['failure'],
            ],
        ], $result['success'] > 0 ? Response::HTTP_OK : Response::HTTP_PARTIAL_CONTENT);
    }

    /**
     * Send route closure alert.
     * POST /api/send-route-alert
     */
    public function sendRouteAlert(SendAlertRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $message = $validated['message'] ?? 'تنبيه: الطريق مغلق، اتبع المسار الجديد';
        $routeData = $validated['route_data'] ?? [];
        $driverIds = $validated['driver_ids'] ?? [];

        $result = $this->fcmService->sendRouteAlert($message, $routeData, $driverIds);

        $this->storeLog($request, [
            'type' => 'route',
            'title' => FCMNotificationService::TITLE_ROUTE_ALERT,
            'message' => $message,
            'payload' => $routeData,
            'target_scope' => empty($driverIds) ? 'all_drivers' : 'selected_drivers',
            'target_driver_ids' => $driverIds,
            'total_drivers' => $result['total'],
            'success_count' => $result['success'],
            'failure_count' => $result['failure'],
        ]);

        return response()->json([
            'message' => 'تم إرسال تنبيه المسار بنجاح.',
            'data' => [
                'total_drivers' => $result['total'],
                'success_count' => $result['success'],
                'failure_count' => $result['failure'],
            ],
        ]);
    }

    /**
     * Send map update notification.
     * POST /api/send-map-update
     */
    public function sendMapUpdate(SendAlertRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $message = $validated['message'] ?? 'تم تحديث الخريطة، يرجى تحديث التطبيق';
        $routeId = $validated['route_id'] ?? null;
        $driverIds = $validated['driver_ids'] ?? [];

        $result = $this->fcmService->sendMapUpdate($message, $routeId, $driverIds);

        $this->storeLog($request, [
            'type' => 'map',
            'title' => FCMNotificationService::TITLE_MAP_UPDATE,
            'message' => $message,
            'payload' => ['route_id' => $routeId],
            'target_scope' => empty($driverIds) ? 'all_drivers' : 'selected_drivers',
            'target_driver_ids' => $driverIds,
            'total_drivers' => $result['total'],
            'success_count' => $result['success'],
            'failure_count' => $result['failure'],
        ]);

        return response()->json([
            'message' => 'تم إرسال تحديث الخريطة بنجاح.',
            'data' => [
                'total_drivers' => $result['total'],
                'success_count' => $result['success'],
                'failure_count' => $result['failure'],
            ],
        ]);
    }

    /**
     * List delivery logs.
     * GET /api/admin/notification-logs
     */
    public function logs(Request $request): JsonResponse
    {
        $logs = NotificationLog::query()
            ->with('admin:id,name,email')
            ->latest()
            ->limit((int) min((int) $request->query('limit', 50), 100))
            ->get()
            ->map(function (NotificationLog $log) {
                return [
                    'id' => $log->id,
                    'type' => $log->type,
                    'title' => $log->title,
                    'message' => $log->message,
                    'target_scope' => $log->target_scope,
                    'target_driver_ids' => $log->target_driver_ids ?? [],
                    'total_drivers' => $log->total_drivers,
                    'success_count' => $log->success_count,
                    'failure_count' => $log->failure_count,
                    'payload' => $log->payload,
                    'admin' => $log->admin ? [
                        'id' => $log->admin->id,
                        'name' => $log->admin->name,
                        'email' => $log->admin->email,
                    ] : null,
                    'created_at' => $log->created_at?->toISOString(),
                ];
            })
            ->values();

        return response()->json([
            'message' => 'تم جلب سجل الإشعارات بنجاح.',
            'data' => [
                'logs' => $logs,
            ],
        ]);
    }

    /**
     * Retry sending for a previous delivery log.
     * POST /api/admin/notification-logs/{log}/retry
     */
    public function retry(Request $request, NotificationLog $log): JsonResponse
    {
        $driverIds = is_array($log->target_driver_ids) ? $log->target_driver_ids : [];

        if ($log->type === 'route') {
            $result = $this->fcmService->sendRouteAlert(
                $log->message,
                is_array($log->payload) ? $log->payload : [],
                $driverIds
            );
        } elseif ($log->type === 'map') {
            $payload = is_array($log->payload) ? $log->payload : [];
            $result = $this->fcmService->sendMapUpdate(
                $log->message,
                isset($payload['route_id']) ? (int) $payload['route_id'] : null,
                $driverIds
            );
        } else {
            $result = empty($driverIds)
                ? $this->fcmService->sendToAllDrivers(
                    $log->title ?? FCMNotificationService::TITLE_GENERAL_ALERT,
                    $log->message,
                    is_array($log->payload) ? $log->payload : []
                )
                : $this->fcmService->sendToDriversByIds(
                    $driverIds,
                    $log->title ?? FCMNotificationService::TITLE_GENERAL_ALERT,
                    $log->message,
                    is_array($log->payload) ? $log->payload : []
                );
        }

        $newLog = $this->storeLog($request, [
            'type' => $log->type,
            'title' => $log->title,
            'message' => $log->message,
            'payload' => $log->payload,
            'target_scope' => $log->target_scope,
            'target_driver_ids' => $driverIds,
            'total_drivers' => $result['total'],
            'success_count' => $result['success'],
            'failure_count' => $result['failure'],
        ]);

        return response()->json([
            'message' => 'تمت إعادة الإرسال بنجاح.',
            'data' => [
                'log_id' => $newLog->id,
                'total_drivers' => $result['total'],
                'success_count' => $result['success'],
                'failure_count' => $result['failure'],
            ],
        ]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function storeLog(Request $request, array $attributes): NotificationLog
    {
        $attributes['admin_user_id'] = $request->user()?->id;

        return NotificationLog::create($attributes);
    }
}
