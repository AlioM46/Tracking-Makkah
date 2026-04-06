<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class GeoDataMinification
{
    /**
     * Minimum response size (in bytes) to apply gzip compression.
     */
    private const COMPRESSION_THRESHOLD = 1024;

    /**
     * Decimal places for coordinate rounding (5 = ~1 meter accuracy).
     */
    private const COORDINATE_PRECISION = 5;

    /**
     * Handle an incoming request.
     *
     * @param \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response) $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $response instanceof JsonResponse) {
            return $response;
        }

        // Minify geo-data in response
        $data = $response->getData(true);
        $minifiedData = $this->minifyGeoData($data);
        $response->setData($minifiedData);

        // Apply gzip compression for large responses
        $content = $response->getContent();
        
        if (strlen($content) > self::COMPRESSION_THRESHOLD && $this->acceptsGzip($request)) {
            $compressed = gzencode($content, 6);
            
            if ($compressed !== false) {
                $response->setContent($compressed);
                $response->headers->set('Content-Encoding', 'gzip');
                $response->headers->set('Content-Length', strlen($compressed));
                $response->headers->set('Vary', 'Accept-Encoding');
            }
        }

        return $response;
    }

    /**
     * Check if client accepts gzip encoding.
     */
    private function acceptsGzip(Request $request): bool
    {
        $acceptEncoding = $request->header('Accept-Encoding', '');

        return str_contains($acceptEncoding, 'gzip');
    }

    /**
     * Recursively minify geo-data in the response.
     *
     * @param mixed $data
     * @return mixed
     */
    private function minifyGeoData(mixed $data): mixed
    {
        if (is_array($data)) {
            return $this->processArray($data);
        }

        return $data;
    }

    /**
     * Process array data for minification.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function processArray(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                // Check if this is a coordinate pair
                if ($this->isCoordinatePair($value)) {
                    $result[$key] = $this->roundCoordinatePair($value);
                }
                // Check if this is a coordinates array
                elseif ($this->isCoordinatesArray($value)) {
                    $result[$key] = $this->roundCoordinatesArray($value);
                }
                // Recursively process nested arrays
                else {
                    $result[$key] = $this->processArray($value);
                }
            } elseif (is_float($value) && $this->isCoordinateKey($key)) {
                // Round individual coordinate values
                $result[$key] = round($value, self::COORDINATE_PRECISION);
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    /**
     * Check if array is a coordinate pair [lat, lng].
     *
     * @param array<mixed> $array
     */
    private function isCoordinatePair(array $array): bool
    {
        if (count($array) !== 2) {
            return false;
        }

        $keys = array_keys($array);

        // Check for associative keys
        if (isset($array['lat'], $array['lng'])) {
            return is_numeric($array['lat']) && is_numeric($array['lng']);
        }

        // Check for indexed array
        if ($keys === [0, 1]) {
            return is_numeric($array[0]) && is_numeric($array[1]);
        }

        return false;
    }

    /**
     * Check if array is a coordinates array.
     *
     * @param array<mixed> $array
     */
    private function isCoordinatesArray(array $array): bool
    {
        if (empty($array)) {
            return false;
        }

        // Check first element
        $first = reset($array);

        return is_array($first) && $this->isCoordinatePair($first);
    }

    /**
     * Round a coordinate pair.
     *
     * @param array<string|int, float> $pair
     * @return array<string|int, float>
     */
    private function roundCoordinatePair(array $pair): array
    {
        if (isset($pair['lat'], $pair['lng'])) {
            return [
                'lat' => round((float) $pair['lat'], self::COORDINATE_PRECISION),
                'lng' => round((float) $pair['lng'], self::COORDINATE_PRECISION),
            ];
        }

        return [
            round((float) $pair[0], self::COORDINATE_PRECISION),
            round((float) $pair[1], self::COORDINATE_PRECISION),
        ];
    }

    /**
     * Round all coordinates in an array.
     *
     * @param array<int, array<string|int, float>> $coordinates
     * @return array<int, array<string|int, float>>
     */
    private function roundCoordinatesArray(array $coordinates): array
    {
        return array_map(
            fn ($coord) => $this->roundCoordinatePair($coord),
            $coordinates
        );
    }

    /**
     * Check if key name suggests it's a coordinate.
     */
    private function isCoordinateKey(string $key): bool
    {
        $coordinateKeys = ['lat', 'lng', 'latitude', 'longitude', 'x', 'y'];

        return in_array(strtolower($key), $coordinateKeys, true);
    }
}
