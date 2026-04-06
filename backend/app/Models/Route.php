<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Route extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'path',
        'is_active',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Convert an array of coordinates to a PostGIS LineString.
     *
     * @param array<int, array{0: float, 1: float}> $coordinates Array of [lat, lng] pairs
     */
    public static function coordinatesToLineString(array $coordinates): string
    {
        $points = array_map(function ($coord) {
            $lng = $coord[1];
            $lat = $coord[0];
            return "{$lng} {$lat}";
        }, $coordinates);

        return 'SRID=4326;LINESTRING(' . implode(', ', $points) . ')';
    }

    /**
     * Convert PostGIS geometry to array of coordinates.
     *
     * @return array<int, array{lat: float, lng: float}>
     */
    public function getCoordinatesAttribute(): array
    {
        if (empty($this->path)) {
            return [];
        }

        $result = DB::selectOne(
            "SELECT ST_AsGeoJSON(?) as geojson",
            [$this->path]
        );

        if (! $result || ! $result->geojson) {
            return [];
        }

        $geoJson = json_decode($result->geojson, true);

        if (! isset($geoJson['coordinates'])) {
            return [];
        }

        return array_map(function ($point) {
            return [
                'lat' => $point[1],
                'lng' => $point[0],
            ];
        }, $geoJson['coordinates']);
    }

    /**
     * Set the path from coordinates array.
     *
     * @param array<int, array{0: float, 1: float}> $coordinates
     */
    public function setCoordinates(array $coordinates): void
    {
        $lineString = self::coordinatesToLineString($coordinates);

        DB::statement(
            "UPDATE routes SET path = ST_GeomFromEWKT(?) WHERE id = ?",
            [$lineString, $this->id]
        );

        $this->refresh();
    }

    /**
     * Create a route with coordinates.
     *
     * @param array<string, mixed> $attributes
     * @param array<int, array{0: float, 1: float}> $coordinates
     */
    public static function createWithCoordinates(array $attributes, array $coordinates): self
    {
        $lineString = self::coordinatesToLineString($coordinates);

        $route = new self();
        $route->name = $attributes['name'];
        $route->is_active = $attributes['is_active'] ?? false;

        DB::statement(
            "INSERT INTO routes (name, path, is_active, created_at, updated_at) 
             VALUES (?, ST_GeomFromEWKT(?), ?, NOW(), NOW())",
            [$route->name, $lineString, $route->is_active]
        );

        return self::latest()->first();
    }

    /**
     * Get the latest active route.
     */
    public static function getLatestActive(): ?self
    {
        return self::where('is_active', true)
            ->latest()
            ->first();
    }

    /**
     * Scope to filter active routes.
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
