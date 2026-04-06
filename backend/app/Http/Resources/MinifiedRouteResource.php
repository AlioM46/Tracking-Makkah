<?php

declare(strict_types=1);

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MinifiedRouteResource extends JsonResource
{
    /**
     * Decimal places for coordinate precision (5 = ~1 meter accuracy).
     */
    private const PRECISION = 5;

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'n' => $this->name,
            'a' => $this->is_active,
            'c' => $this->minifyCoordinates($this->coordinates),
            'u' => $this->updated_at?->timestamp,
        ];
    }

    /**
     * Minify coordinates array.
     *
     * @param array<int, array{lat: float, lng: float}> $coordinates
     * @return array<int, array<int, float>>
     */
    private function minifyCoordinates(array $coordinates): array
    {
        return array_map(function ($coord) {
            return [
                round($coord['lat'], self::PRECISION),
                round($coord['lng'], self::PRECISION),
            ];
        }, $coordinates);
    }
}
