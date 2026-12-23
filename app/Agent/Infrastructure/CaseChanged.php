<?php

namespace App\Agent\Infrastructure;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

final readonly class CaseChanged implements ShouldBroadcastNow, ShouldDispatchAfterCommit
{
    public function __construct(private string $tenant, public string $caseId, public int $version) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('tenant.'.$this->tenant);
    }
}
