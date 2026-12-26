<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ParkingStateUpdated implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public function __construct(public array $state) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('parking.operator')];
    }

    public function broadcastAs(): string
    {
        return 'parking.state.updated';
    }
}
