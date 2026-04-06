<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class DriverLocation extends Model
{
    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'user_id',
        'location',
        'speed',
        'heading',
        'is_online',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'speed' => 'float',
        'heading' => 'float',
        'is_online' => 'boolean',
    ];

    /**
     * Get the driver (user) that owns the location.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Get the coordinates as lat/lng array.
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
            'lat' => $geoJson['coordinates'][1],
            'lng' => $geoJson['coordinates'][0],
        ];
    }

    /**
     * Update or create driver location.
     *
     * @param int $userId
     * @param array{0: float, 1: float} $coordinates [lat, lng]
     * @param float|null $speed
     * @param float|null $heading
     */
    public static function updateDriverLocation(
        int $userId,
        array $coordinates,
        ?float $speed = null,
        ?float $heading = null
    ): self {
        $lat = $coordinates[0];
        $lng = $coordinates[1];
        $pointWkt = "SRID=4326;POINT({$lng} {$lat})";

        $existing = self::where('user_id', $userId)->first();

        if ($existing) {
            DB::statement(
                "UPDATE driver_locations 
                 SET location = ST_GeomFromEWKT(?), 
                     speed = ?, 
                     heading = ?, 
                     is_online = true, 
                     updated_at = NOW() 
                 WHERE user_id = ?",
                [$pointWkt, $speed, $heading, $userId]
            );

            return $existing->fresh();
        }

        DB::statement(
            "INSERT INTO driver_locations (user_id, location, speed, heading, is_online, created_at, updated_at) 
             VALUES (?, ST_GeomFromEWKT(?), ?, ?, true, NOW(), NOW())",
            [$userId, $pointWkt, $speed, $heading]
        );

        return self::where('user_id', $userId)->first();
    }

    /**
     * Get all online drivers with their locations.
     *
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public static function getOnlineDrivers()
    {
        return self::with('user:id,name,email,bus_number')
            ->where('is_online', true)
            ->where('updated_at', '>=', now()->subMinutes(5))
            ->get();
    }

    /**
     * Mark driver as offline.
     */
    public function markOffline(): void
    {
        $this->update(['is_online' => false]);
    }

    /**
     * Mark driver as online.
     */
    public function markOnline(): void
    {
        $this->update(['is_online' => true]);
    }
}
