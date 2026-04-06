<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class RouteSession extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'route_id',
        'started_at',
        'ended_at',
        'total_distance_meters',
        'total_duration_seconds',
        'average_speed',
        'off_track_count',
        'status',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'total_distance_meters' => 'float',
        'total_duration_seconds' => 'integer',
        'average_speed' => 'float',
        'off_track_count' => 'integer',
    ];

    /**
     * Get the user (driver) for this session.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the route for this session.
     */
    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    /**
     * Start a new route session.
     */
    public static function startSession(int $userId, int $routeId): self
    {
        return self::create([
            'user_id' => $userId,
            'route_id' => $routeId,
            'started_at' => now(),
            'status' => 'in_progress',
        ]);
    }

    /**
     * End the current session.
     */
    public function endSession(): void
    {
        $this->calculateMetrics();
        
        $this->update([
            'ended_at' => now(),
            'status' => 'completed',
        ]);
    }

    /**
     * Abandon the session.
     */
    public function abandonSession(): void
    {
        $this->update([
            'ended_at' => now(),
            'status' => 'abandoned',
        ]);
    }

    /**
     * Calculate session metrics from movement logs.
     */
    public function calculateMetrics(): void
    {
        $endTime = $this->ended_at ?? now();
        
        // Calculate duration
        $durationSeconds = $this->started_at->diffInSeconds($endTime);

        // Calculate total distance using PostGIS
        $distanceResult = DB::selectOne(
            "SELECT ST_Length(
                ST_MakeLine(location ORDER BY recorded_at)::geography
            ) as total_distance
            FROM movement_logs
            WHERE user_id = ?
            AND route_id = ?
            AND recorded_at BETWEEN ? AND ?",
            [$this->user_id, $this->route_id, $this->started_at, $endTime]
        );

        $totalDistance = $distanceResult->total_distance ?? 0;

        // Calculate average speed (m/s to km/h)
        $averageSpeed = $durationSeconds > 0 
            ? ($totalDistance / $durationSeconds) * 3.6 
            : 0;

        // Count off-track incidents
        $offTrackCount = MovementLog::where('user_id', $this->user_id)
            ->where('route_id', $this->route_id)
            ->where('is_off_track', true)
            ->whereBetween('recorded_at', [$this->started_at, $endTime])
            ->count();

        $this->update([
            'total_distance_meters' => round($totalDistance, 2),
            'total_duration_seconds' => $durationSeconds,
            'average_speed' => round($averageSpeed, 2),
            'off_track_count' => $offTrackCount,
        ]);
    }

    /**
     * Get formatted duration.
     */
    public function getFormattedDurationAttribute(): string
    {
        if (! $this->total_duration_seconds) {
            return '00:00:00';
        }

        $hours = floor($this->total_duration_seconds / 3600);
        $minutes = floor(($this->total_duration_seconds % 3600) / 60);
        $seconds = $this->total_duration_seconds % 60;

        return sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);
    }

    /**
     * Get formatted distance in km.
     */
    public function getFormattedDistanceAttribute(): string
    {
        if (! $this->total_distance_meters) {
            return '0.00 كم';
        }

        return number_format($this->total_distance_meters / 1000, 2) . ' كم';
    }

    /**
     * Get active session for a user.
     */
    public static function getActiveSession(int $userId): ?self
    {
        return self::where('user_id', $userId)
            ->where('status', 'in_progress')
            ->latest('started_at')
            ->first();
    }

    /**
     * Scope for completed sessions.
     */
    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    /**
     * Scope for date range.
     */
    public function scopeForDateRange($query, string $startDate, string $endDate)
    {
        return $query->whereBetween('started_at', [$startDate, $endDate]);
    }
}
