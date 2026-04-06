<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Route;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RouteUpdated implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    /**
     * The route instance.
     */
    public Route $route;

    /**
     * The coordinates array.
     *
     * @var array<int, array{lat: float, lng: float}>
     */
    public array $coordinates;

    /**
     * Create a new event instance.
     */
    public function __construct(Route $route)
    {
        $this->route = $route;
        $this->coordinates = $route->coordinates;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new Channel('navigation'),
        ];
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'route.updated';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'route_id' => $this->route->id,
            'name' => $this->route->name,
            'is_active' => $this->route->is_active,
            'coordinates' => $this->coordinates,
            'updated_at' => $this->route->updated_at?->toISOString(),
        ];
    }
}
