<?php

namespace App\Agent\Infrastructure;

use App\Agent\Application\AgentRuntimeInterface;
use App\Observability\AgentTelemetry;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

final class ProcessAgentWork implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $timeout = 50;

    public int $tries = 1;

    public int $uniqueFor = 120;

    public function __construct(public readonly string $workId) {}

    public function uniqueId(): string
    {
        return $this->workId;
    }

    public function handle(AgentRuntimeInterface $runtime, AgentTelemetry $telemetry): void
    {
        $work = DB::table('agent_work')->where('id', $this->workId)->first(['case_id', 'traceparent']);
        if ($work) {
            $telemetry->span('agent.work', ['agent.work.id' => $this->workId, 'case.id' => $work->case_id],
                fn () => $runtime->tick($this->workId), $work->traceparent);
        }
    }
}
