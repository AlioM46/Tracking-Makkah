<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class MovementLog extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'route_id',
        'location',
        'speed',
        'heading',
        'deviation_meters',
        'is_off_track',
        'is_snapped',
        'recorded_at',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'speed' => 'float',
        'heading' => 'float',
        'deviation_meters' => 'float',
        'is_off_track' => 'boolean',
        'is_snapped' => 'boolean',
        'recorded_at' => 'datetime',
    ];

    /**
     * Get the user (driver) for this log.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the route for this log.
     */
    public function route(): BelongsTo
    {
        return $this->belongsTo(Route::class);
    }

    /**
     * Get coordinates as lat/lng array.
     *
     * @return array{lat: float, lng: float}|null
     */
    public function getCoordinatesAttribute(): ?array
    {
        if (empty($this->location)) {
            return null;
        }

        $result = DB::selectOne(
            "SELECT ST_AsGeoJSON(?) as geojson",
            [$this->location]
        );

        if (! $result || ! $result->geojson) {
            return null;
        }

        $geoJson = json_decode($result->geojson, true);

        if (! isset($geoJson['coordinates'])) {
            return null;
        }

        return [
            'lat' => round($geoJson['coordinates'][1], 5),
            'lng' => round($geoJson['coordinates'][0], 5),
        ];
    }

    /**
     * Create a movement log entry.
     *
     * @param int $userId
     * @param int|null $routeId
     * @param array{0: float, 1: float} $coordinates [lat, lng]
     * @param float|null $speed
     * @param float|null $heading
     */
    public static function logMovement(
        int $userId,
        ?int $routeId,
        array $coordinates,
        ?float $speed = null,
        ?float $heading = null
    ): self {
        $lat = $coordinates[0];
        $lng = $coordinates[1];
        $pointWkt = "SRID=4326;POINT({$lng} {$lat})";

        DB::statement(
            "INSERT INTO movement_logs (user_id, route_id, location, speed, heading, recorded_at, created_at, updated_at) 
             VALUES (?, ?, ST_GeomFromEWKT(?), ?, ?, NOW(), NOW(), NOW())",
            [$userId, $routeId, $pointWkt, $speed, $heading]
        );

        return self::where('user_id', $userId)->latest()->first();
    }

    /**
     * Calculate deviation from route.
     */
    public function calculateDeviation(): ?float
    {
        if (! $this->route_id) {
            return null;
        }

        $result = DB::selectOne(
            "SELECT ST_Distance(
                ml.location::geography,
                r.path::geography
            ) as deviation
            FROM movement_logs ml
            JOIN routes r ON r.id = ml.route_id
            WHERE ml.id = ?",
            [$this->id]
        );

        return $result->deviation ?? null;
    }

    /**
     * Mark as snapped with deviation.
     */
    public function snap(float $deviation, float $offTrackThreshold = 50.0): void
    {
        $this->update([
            'deviation_meters' => $deviation,
            'is_off_track' => $deviation > $offTrackThreshold,
            'is_snapped' => true,
        ]);
    }

    /**
     * Get logs for a specific time range.
     */
    public static function forDateRange(int $userId, string $startDate, string $endDate)
    {
        return self::where('user_id', $userId)
            ->whereBetween('recorded_at', [$startDate, $endDate])
            ->orderBy('recorded_at')
            ->get();
    }

    /**
     * Get off-track count for a user in a time range.
     */
    public static function offTrackCount(int $userId, string $startDate, string $endDate): int
    {
        return self::where('user_id', $userId)
            ->where('is_off_track', true)
            ->whereBetween('recorded_at', [$startDate, $endDate])
            ->count();
    }
}
