<?php

namespace App\Jobs;

use App\Services\DriverNavigation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class PlanDriverRoute implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [2, 5];

    public function __construct(public string $sessionId, public string $reason)
    {
        $this->onConnection('database')->onQueue('parking');
    }

    public function handle(DriverNavigation $navigation): void
    {
        $navigation->plan($this->sessionId, $this->reason);
    }
}
