<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\MovementLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class SnapToRouteJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Off-track threshold in meters.
     */
    private const OFF_TRACK_THRESHOLD = 50.0;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * The number of seconds to wait before retrying the job.
     */
    public int $backoff = 60;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public int $movementLogId
    ) {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $log = MovementLog::find($this->movementLogId);

        if (! $log) {
            Log::warning('SnapToRouteJob: Movement log not found', ['id' => $this->movementLogId]);
            return;
        }

        if ($log->is_snapped) {
            return;
        }

        if (! $log->route_id) {
            $log->update(['is_snapped' => true]);
            return;
        }

        try {
            $deviation = $this->calculateDeviation($log);

            if ($deviation !== null) {
                $log->snap($deviation, self::OFF_TRACK_THRESHOLD);

                Log::info('SnapToRouteJob: Point snapped', [
                    'movement_log_id' => $log->id,
                    'deviation' => $deviation,
                    'is_off_track' => $deviation > self::OFF_TRACK_THRESHOLD,
                ]);
            }
        } catch (\Exception $e) {
            Log::error('SnapToRouteJob: Failed to snap point', [
                'movement_log_id' => $log->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Calculate deviation from route using PostGIS.
     */
    private function calculateDeviation(MovementLog $log): ?float
    {
        $result = DB::selectOne(
            "SELECT ST_Distance(
                ml.location::geography,
                r.path::geography
            ) as deviation
            FROM movement_logs ml
            JOIN routes r ON r.id = ml.route_id
            WHERE ml.id = ?",
            [$log->id]
        );

        return $result->deviation ?? null;
    }

    /**
     * Process batch of unsnapped movement logs.
     */
    public static function processBatch(int $batchSize = 100): int
    {
        $logs = MovementLog::where('is_snapped', false)
            ->whereNotNull('route_id')
            ->limit($batchSize)
            ->get();

        foreach ($logs as $log) {
            self::dispatch($log->id);
        }

        return $logs->count();
    }
}
