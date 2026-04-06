<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\CloudMessage;
use Kreait\Firebase\Messaging\Notification;

class FCMNotificationService
{
    /**
     * Notification titles in Arabic.
     */
    public const TITLE_ROUTE_ALERT = 'تنبيه مسار';
    public const TITLE_MAP_UPDATE = 'تحديث خريطة';
    public const TITLE_SUPERVISOR_MESSAGE = 'رسالة من المشرف';
    public const TITLE_GENERAL_ALERT = 'تنبيه';

    private ?Messaging $messaging = null;
    private bool $messagingResolved = false;

    /**
     * Send notification to a single device.
     *
     * @param string $fcmToken
     * @param string $title
     * @param string $body
     * @param array<string, mixed> $data
     * @return bool
     */
    public function sendToDevice(
        string $fcmToken,
        string $title,
        string $body,
        array $data = []
    ): bool {
        $messaging = $this->resolveMessaging();

        if (! $messaging) {
            Log::warning('FCM messaging is not configured. Skipping single-device notification.');
            return false;
        }

        try {
            $message = CloudMessage::withTarget('token', $fcmToken)
                ->withNotification(Notification::create($title, $body))
                ->withData($this->prepareData($data));

            $messaging->send($message);

            return true;
        } catch (\Exception $e) {
            Log::error('FCM send to device failed', [
                'token' => substr($fcmToken, 0, 20) . '...',
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Send notification to multiple devices.
     *
     * @param array<int, string> $fcmTokens
     * @param string $title
     * @param string $body
     * @param array<string, mixed> $data
     * @return array{success: int, failure: int, invalid_tokens: array<int, string>}
     */
    public function sendToMultipleDevices(
        array $fcmTokens,
        string $title,
        string $body,
        array $data = []
    ): array {
        $messaging = $this->resolveMessaging();

        if (! $messaging) {
            Log::warning('FCM messaging is not configured. Skipping multicast notification.');

            return [
                'success' => 0,
                'failure' => count($fcmTokens),
                'invalid_tokens' => [],
            ];
        }

        $successCount = 0;
        $failureCount = 0;
        $invalidTokens = [];

        $message = CloudMessage::new()
            ->withNotification(Notification::create($title, $body))
            ->withData($this->prepareData($data));

        try {
            $report = $messaging->sendMulticast($message, $fcmTokens);

            $successCount = $report->successes()->count();
            $failureCount = $report->failures()->count();

            if ($failureCount > 0) {
                foreach ($report->failures()->getItems() as $failure) {
                    $targetToken = null;
                    if (method_exists($failure, 'target') && $failure->target()) {
                        $target = $failure->target();
                        if (is_object($target) && method_exists($target, 'value')) {
                            $targetToken = $target->value();
                        } elseif (is_string($target)) {
                            $targetToken = $target;
                        }
                    }

                    $errorMessage = $failure->error()->getMessage();
                    if ($targetToken && $this->shouldPruneToken($errorMessage)) {
                        $invalidTokens[] = $targetToken;
                    }

                    Log::warning('FCM multicast failure', [
                        'error' => $errorMessage,
                        'token_prefix' => $targetToken ? substr($targetToken, 0, 20) . '...' : null,
                    ]);
                }
            }
        } catch (\Exception $e) {
            Log::error('FCM multicast failed', [
                'error' => $e->getMessage(),
            ]);
            $failureCount = count($fcmTokens);
        }

        return [
            'success' => $successCount,
            'failure' => $failureCount,
            'invalid_tokens' => array_values(array_unique($invalidTokens)),
        ];
    }

    /**
     * Send notification to all drivers.
     *
     * @param string $title
     * @param string $body
     * @param array<string, mixed> $data
     * @return array{success: int, failure: int, total: int}
     */
    public function sendToAllDrivers(
        string $title,
        string $body,
        array $data = []
    ): array {
        $drivers = User::where('role', 'driver')
            ->whereNotNull('fcm_token')
            ->get(['id', 'fcm_token']);

        if ($drivers->isEmpty()) {
            return [
                'success' => 0,
                'failure' => 0,
                'total' => 0,
            ];
        }

        $result = $this->sendToMultipleDevices(
            $drivers->pluck('fcm_token')->all(),
            $title,
            $body,
            $data
        );
        $this->cleanupInvalidTokens($result['invalid_tokens']);

        return [
            'success' => $result['success'],
            'failure' => $result['failure'],
            'total' => $drivers->count(),
        ];
    }

    /**
     * Send notification to selected drivers by IDs.
     *
     * @param array<int, int> $driverIds
     * @param string $title
     * @param string $body
     * @param array<string, mixed> $data
     * @return array{success: int, failure: int, total: int}
     */
    public function sendToDriversByIds(
        array $driverIds,
        string $title,
        string $body,
        array $data = []
    ): array {
        $drivers = User::query()
            ->where('role', 'driver')
            ->whereIn('id', $driverIds)
            ->whereNotNull('fcm_token')
            ->get(['id', 'fcm_token']);

        if ($drivers->isEmpty()) {
            return [
                'success' => 0,
                'failure' => 0,
                'total' => 0,
            ];
        }

        $result = $this->sendToMultipleDevices(
            $drivers->pluck('fcm_token')->all(),
            $title,
            $body,
            $data
        );
        $this->cleanupInvalidTokens($result['invalid_tokens']);

        return [
            'success' => $result['success'],
            'failure' => $result['failure'],
            'total' => $drivers->count(),
        ];
    }

    /**
     * Send route alert to all drivers.
     *
     * @param string $message
     * @param array<string, mixed> $routeData
     * @return array{success: int, failure: int, total: int}
     */
    public function sendRouteAlert(string $message, array $routeData = [], array $driverIds = []): array
    {
        $payload = array_merge(['type' => 'route_alert'], $routeData);

        if (! empty($driverIds)) {
            return $this->sendToDriversByIds(
                $driverIds,
                self::TITLE_ROUTE_ALERT,
                $message,
                $payload
            );
        }

        return $this->sendToAllDrivers(self::TITLE_ROUTE_ALERT, $message, $payload);
    }

    /**
     * Send map update notification to all drivers.
     *
     * @param string $message
     * @param int|null $routeId
     * @return array{success: int, failure: int, total: int}
     */
    public function sendMapUpdate(string $message, ?int $routeId = null, array $driverIds = []): array
    {
        $data = ['type' => 'map_update'];

        if ($routeId) {
            $data['route_id'] = (string) $routeId;
        }

        if (! empty($driverIds)) {
            return $this->sendToDriversByIds(
                $driverIds,
                self::TITLE_MAP_UPDATE,
                $message,
                $data
            );
        }

        return $this->sendToAllDrivers(self::TITLE_MAP_UPDATE, $message, $data);
    }

    /**
     * Send supervisor message to specific driver.
     *
     * @param User $driver
     * @param string $message
     * @return bool
     */
    public function sendSupervisorMessage(User $driver, string $message): bool
    {
        if (! $driver->fcm_token) {
            return false;
        }

        return $this->sendToDevice(
            $driver->fcm_token,
            self::TITLE_SUPERVISOR_MESSAGE,
            $message,
            ['type' => 'supervisor_message']
        );
    }

    /**
     * Send notification to a topic.
     *
     * @param string $topic
     * @param string $title
     * @param string $body
     * @param array<string, mixed> $data
     * @return bool
     */
    public function sendToTopic(
        string $topic,
        string $title,
        string $body,
        array $data = []
    ): bool {
        $messaging = $this->resolveMessaging();

        if (! $messaging) {
            Log::warning('FCM messaging is not configured. Skipping topic notification.');
            return false;
        }

        try {
            $message = CloudMessage::withTarget('topic', $topic)
                ->withNotification(Notification::create($title, $body))
                ->withData($this->prepareData($data));

            $messaging->send($message);

            return true;
        } catch (\Exception $e) {
            Log::error('FCM send to topic failed', [
                'topic' => $topic,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Subscribe device to a topic.
     *
     * @param string $fcmToken
     * @param string $topic
     * @return bool
     */
    public function subscribeToTopic(string $fcmToken, string $topic): bool
    {
        $messaging = $this->resolveMessaging();

        if (! $messaging) {
            Log::warning('FCM messaging is not configured. Skipping topic subscription.');
            return false;
        }

        try {
            $messaging->subscribeToTopic($topic, [$fcmToken]);

            return true;
        } catch (\Exception $e) {
            Log::error('FCM subscribe to topic failed', [
                'topic' => $topic,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Unsubscribe device from a topic.
     *
     * @param string $fcmToken
     * @param string $topic
     * @return bool
     */
    public function unsubscribeFromTopic(string $fcmToken, string $topic): bool
    {
        $messaging = $this->resolveMessaging();

        if (! $messaging) {
            Log::warning('FCM messaging is not configured. Skipping topic unsubscription.');
            return false;
        }

        try {
            $messaging->unsubscribeFromTopic($topic, [$fcmToken]);

            return true;
        } catch (\Exception $e) {
            Log::error('FCM unsubscribe from topic failed', [
                'topic' => $topic,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Prepare data payload (all values must be strings).
     *
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private function prepareData(array $data): array
    {
        $prepared = [];

        foreach ($data as $key => $value) {
            $prepared[$key] = is_string($value) ? $value : json_encode($value);
        }

        return $prepared;
    }

    /**
     * Remove unusable tokens returned by FCM failures.
     *
     * @param array<int, string> $tokens
     */
    private function cleanupInvalidTokens(array $tokens): void
    {
        if (empty($tokens)) {
            return;
        }

        User::query()
            ->whereIn('fcm_token', $tokens)
            ->update([
                'fcm_token' => null,
                'fcm_token_updated_at' => now(),
            ]);
    }

    private function shouldPruneToken(string $errorMessage): bool
    {
        $error = strtolower($errorMessage);

        return str_contains($error, 'not a valid fcm registration token')
            || str_contains($error, 'requested entity was not found')
            || str_contains($error, 'registration token is not valid')
            || str_contains($error, 'unregistered');
    }

    private function resolveMessaging(): ?Messaging
    {
        if ($this->messagingResolved) {
            return $this->messaging;
        }

        $this->messagingResolved = true;

        try {
            $this->messaging = App::make(Messaging::class);
        } catch (\Throwable $e) {
            Log::warning('Firebase messaging service could not be resolved.', [
                'error' => $e->getMessage(),
            ]);
            $this->messaging = null;
        }

        return $this->messaging;
    }
}
