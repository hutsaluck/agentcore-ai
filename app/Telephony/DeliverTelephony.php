<?php

namespace App\Telephony;

use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class DeliverTelephony implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $timeout = 28;

    public int $tries = 1;

    public int $uniqueFor = 120;

    public function __construct(public readonly string $approvalId) {}

    public function uniqueId(): string
    {
        return $this->approvalId;
    }

    public function handle(TwilioDelivery $delivery): void
    {
        $delivery->deliver($this->approvalId);
    }
}
