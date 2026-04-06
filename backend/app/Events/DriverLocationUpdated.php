<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\DriverLocation;
use App\Models\User;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class DriverLocationUpdated implements ShouldBroadcast
{
    use Dispatchable;
    use InteractsWithSockets;
    use SerializesModels;

    /**
     * The driver user.
     */
    public User $driver;

    /**
     * The driver location.
     */
    public DriverLocation $location;

    /**
     * The coordinates.
     *
     * @var array{lat: float, lng: float}|null
     */
    public ?array $coordinates;

    /**
     * Create a new event instance.
     */
    public function __construct(User $driver, DriverLocation $location)
    {
        $this->driver = $driver;
        $this->location = $location;
        $this->coordinates = $location->coordinates;
    }

    /**
     * Get the channels the event should broadcast on.
     *
     * @return array<int, \Illuminate\Broadcasting\Channel>
     */
    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('admin-tracking'),
        ];
    }

    /**
     * The event's broadcast name.
     */
    public function broadcastAs(): string
    {
        return 'driver.location.updated';
    }

    /**
     * Get the data to broadcast.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'driver_id' => $this->driver->id,
            'driver_name' => $this->driver->name,
            'bus_number' => $this->driver->bus_number,
            'coordinates' => $this->coordinates,
            'speed' => $this->location->speed,
            'heading' => $this->location->heading,
            'is_online' => $this->location->is_online,
            'updated_at' => $this->location->updated_at?->toISOString(),
        ];
    }
}
