<?php

use App\Agent\Application\AgentOrchestratorInterface;
use App\Agent\Application\AgentRuntimeInterface;
use App\Agent\Application\CaseActions;
use App\Agent\Application\ToolRegistryInterface;
use App\Agent\Infrastructure\CaseEvaluator;
use App\Agent\Infrastructure\OllamaProvider;
use App\Agent\Infrastructure\ProcessAgentWork;
use App\Telephony\DeliverTelephony;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

Artisan::command('agent:drain {--limit=100} {--inline}', function (): void {
    $limit = min(500, max(1, (int) $this->option('limit')));
    for ($round = 0; $round < ($this->option('inline') ? $limit : 1); $round++) {
        $ids = DB::table('agent_work')->whereNull('finished_at')->where('available_at', '<=', now())
            ->where(fn ($query) => $query->whereNull('leased_until')->orWhere('leased_until', '<=', now()))
            ->orderBy('available_at')->orderBy('id')->limit($limit)->pluck('id');
        if ($ids->isEmpty()) {
            break;
        }
        foreach ($ids as $id) {
            if ($this->option('inline')) {
                app(AgentRuntimeInterface::class)->tick($id);
            } else {
                ProcessAgentWork::dispatch($id);
            }
        }
    }
})->purpose('Relay durable case work to the configured queue');

Schedule::command('agent:drain')->everyFiveSeconds()->withoutOverlapping(1);
Schedule::call(fn () => DB::table('case_messages')->where('created_at', '<', now()->subDays(config('agentcore.retention_days')))->delete())
    ->name('case-message-retention')->daily()->withoutOverlapping();

Schedule::call(fn () => app(CaseActions::class)->expireApprovals())
    ->name('expire-case-approvals')->everyMinute()->withoutOverlapping();

Artisan::command('agent:evaluate {case} {scenario}', function (): int {
    $scenarios = json_decode(file_get_contents(base_path('evaluations/cases.json')), true, flags: JSON_THROW_ON_ERROR);
    $expectation = $scenarios[$this->argument('scenario')] ?? null;
    if ($expectation === null || ! Str::isUuid($this->argument('case'))) {
        $this->error('Unknown scenario or invalid case ID.');

        return 2;
    }
    $result = app(CaseEvaluator::class)->assess($this->argument('case'), $expectation);
    $this->line(json_encode($result, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

    return $result['passed'] ? 0 : 1;
})->purpose('Evaluate a previously run case against a deterministic dataset');

Artisan::command('agent:replay {case}', function (): int {
    $case = $this->argument('case');
    if (! Str::isUuid($case)) {
        $this->error('Invalid case ID.');

        return 2;
    }
    $snapshot = DB::table('case_snapshots')->where('case_id', $case)->latest('version')->first();
    if (! $snapshot) {
        $this->error('Snapshot not found.');

        return 1;
    }
    $events = DB::table('case_events')->where('case_id', $case)->where('version', '>', $snapshot->version)
        ->orderBy('version')->get(['kind', 'version', 'created_at']);
    $projection = json_decode($snapshot->projection, true, flags: JSON_THROW_ON_ERROR);
    $this->line(json_encode([
        'version' => $snapshot->version, 'status' => $projection['status'], 'agent' => $projection['agent'],
        'subsequent_events' => $events,
    ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));

    return 0;
})->purpose('Inspect a snapshot and subsequent journal events without applying side effects');

Schedule::call(function (): void {
    DB::table('telephony_dispatches')->where('status', 'sending')->where('started_at', '<', now()->subMinutes(2))
        ->update(['status' => 'uncertain', 'updated_at' => now()]);

    if (config('agentcore.telephony.mode') !== 'twilio' || ! config('agentcore.telephony.allow_outbound')) {
        return;
    }
    $ids = DB::table('telephony_dispatches')->where('status', 'pending')->orderBy('created_at')->limit(30)->pluck('id');
    foreach ($ids as $id) {
        DeliverTelephony::dispatch($id);
    }
})->name('telephony-outbox')->everyFiveSeconds()->withoutOverlapping(1);

Artisan::command('agent:probe-local', function (): int {
    if (! app()->environment(['local', 'testing'])) {
        $this->error('The probe is restricted to local synthetic contexts.');

        return 2;
    }
    $agent = app(AgentOrchestratorInterface::class)->agent('supervisor');
    $registry = app(ToolRegistryInterface::class);
    $tools = array_values(array_filter($registry->forAgent($agent), fn (array $tool) => in_array($tool['name'], ['waitForEvent', 'closeCase'], true)));
    $context = [
        'agent' => 'supervisor', 'status' => 'running', 'type' => 'heating',
        'state' => ['completion_verified' => false, 'contractor_contacted' => true, 'contractor_response' => null],
        'pending_evidence' => 'The assigned contractor has not responded. Wait for the participant event.',
    ];
    $result = app(OllamaProvider::class)->decide($context, $tools);
    $this->line(json_encode([
        'provider' => $result->provider, 'tool' => $result->tool, 'tokens' => $result->tokens, 'latency_ms' => $result->latencyMs,
    ], JSON_THROW_ON_ERROR));

    return $result->tool === 'waitForEvent' ? 0 : 1;
})->purpose('Check native function selection on a local Ollama model without mutating a case');

Schedule::command('horizon:snapshot')->everyFiveMinutes()->withoutOverlapping();
