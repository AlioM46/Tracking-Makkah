<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

class PostGISService
{
    /**
     * Convert an array of coordinates to a PostGIS LineString WKT.
     *
     * @param array<int, array{0: float, 1: float}> $coordinates Array of [lat, lng] pairs
     */
    public function coordinatesToLineString(array $coordinates): string
    {
        $points = array_map(function ($coord) {
            $lng = $coord[1];
            $lat = $coord[0];
            return "{$lng} {$lat}";
        }, $coordinates);

        return 'SRID=4326;LINESTRING(' . implode(', ', $points) . ')';
    }

    /**
     * Convert an array of coordinates to a PostGIS Point WKT.
     *
     * @param array{0: float, 1: float} $coordinate [lat, lng] pair
     */
    public function coordinateToPoint(array $coordinate): string
    {
        $lng = $coordinate[1];
        $lat = $coordinate[0];

        return "SRID=4326;POINT({$lng} {$lat})";
    }

    /**
     * Convert PostGIS geometry to GeoJSON.
     *
     * @param string $geometry The geometry column value
     * @return array<string, mixed>|null
     */
    public function geometryToGeoJson(string $geometry): ?array
    {
        $result = DB::selectOne(
            "SELECT ST_AsGeoJSON(?) as geojson",
            [$geometry]
        );

        if (! $result || ! $result->geojson) {
            return null;
        }

        return json_decode($result->geojson, true);
    }

    /**
     * Convert PostGIS LineString to array of [lat, lng] coordinates.
     *
     * @param string $geometry The geometry column value
     * @return array<int, array{lat: float, lng: float}>
     */
    public function lineStringToCoordinates(string $geometry): array
    {
        $geoJson = $this->geometryToGeoJson($geometry);

        if (! $geoJson || ! isset($geoJson['coordinates'])) {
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
     * Convert PostGIS Point to [lat, lng] coordinate.
     *
     * @param string $geometry The geometry column value
     * @return array{lat: float, lng: float}|null
     */
    public function pointToCoordinate(string $geometry): ?array
    {
        $geoJson = $this->geometryToGeoJson($geometry);

        if (! $geoJson || ! isset($geoJson['coordinates'])) {
            return null;
        }

        return [
            'lat' => $geoJson['coordinates'][1],
            'lng' => $geoJson['coordinates'][0],
        ];
    }

    /**
     * Calculate distance between two points in meters.
     *
     * @param array{0: float, 1: float} $point1 [lat, lng]
     * @param array{0: float, 1: float} $point2 [lat, lng]
     */
    public function distanceBetweenPoints(array $point1, array $point2): float
    {
        $point1Wkt = $this->coordinateToPoint($point1);
        $point2Wkt = $this->coordinateToPoint($point2);

        $result = DB::selectOne(
            "SELECT ST_Distance(
                ST_GeomFromEWKT(?)::geography,
                ST_GeomFromEWKT(?)::geography
            ) as distance",
            [$point1Wkt, $point2Wkt]
        );

        return $result->distance ?? 0.0;
    }

    /**
     * Calculate the total length of a LineString in meters.
     *
     * @param string $geometry The geometry column value
     */
    public function lineStringLength(string $geometry): float
    {
        $result = DB::selectOne(
            "SELECT ST_Length(?::geography) as length",
            [$geometry]
        );

        return $result->length ?? 0.0;
    }

    /**
     * Check if a point is within a certain distance (meters) from a LineString.
     *
     * @param array{0: float, 1: float} $point [lat, lng]
     * @param string $lineString The LineString geometry
     * @param float $distanceMeters Distance threshold in meters
     */
    public function isPointNearLineString(array $point, string $lineString, float $distanceMeters): bool
    {
        $pointWkt = $this->coordinateToPoint($point);

        $result = DB::selectOne(
            "SELECT ST_DWithin(
                ST_GeomFromEWKT(?)::geography,
                ?::geography,
                ?
            ) as is_near",
            [$pointWkt, $lineString, $distanceMeters]
        );

        return $result->is_near ?? false;
    }

    /**
     * Get the nearest point on a LineString to a given point.
     *
     * @param array{0: float, 1: float} $point [lat, lng]
     * @param string $lineString The LineString geometry
     * @return array{lat: float, lng: float}|null
     */
    public function nearestPointOnLineString(array $point, string $lineString): ?array
    {
        $pointWkt = $this->coordinateToPoint($point);

        $result = DB::selectOne(
            "SELECT ST_AsGeoJSON(
                ST_ClosestPoint(?, ST_GeomFromEWKT(?))
            ) as geojson",
            [$lineString, $pointWkt]
        );

        if (! $result || ! $result->geojson) {
            return null;
        }

        $geoJson = json_decode($result->geojson, true);

        return [
            'lat' => $geoJson['coordinates'][1],
            'lng' => $geoJson['coordinates'][0],
        ];
    }

    /**
     * Create a buffer around a LineString.
     *
     * @param string $lineString The LineString geometry
     * @param float $bufferMeters Buffer distance in meters
     * @return string The buffered geometry as GeoJSON
     */
    public function bufferLineString(string $lineString, float $bufferMeters): string
    {
        $result = DB::selectOne(
            "SELECT ST_AsGeoJSON(
                ST_Buffer(?::geography, ?)::geometry
            ) as geojson",
            [$lineString, $bufferMeters]
        );

        return $result->geojson ?? '';
    }
}
