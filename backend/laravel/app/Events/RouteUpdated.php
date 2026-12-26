<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RouteUpdated implements ShouldBroadcastNow
{
    use Dispatchable, SerializesModels;

    public function __construct(public string $token, public array $route) {}

    public function broadcastOn(): array
    {
        return [new Channel('parking.session.'.$this->token)];
    }

    public function broadcastAs(): string
    {
        return 'parking.route.updated';
    }
}
