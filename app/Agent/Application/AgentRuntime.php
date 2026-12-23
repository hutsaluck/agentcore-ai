<?php

namespace App\Agent\Application;

use App\Agent\Domain\Decision;
use App\Agent\Domain\ToolResult;
use App\Agent\Infrastructure\CaseRepository;
use App\Agent\Infrastructure\ModelGateway;
use App\Agent\Infrastructure\ProviderUnavailable;
use App\Observability\AgentTelemetry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

final class AgentRuntime implements AgentRuntimeInterface
{
    public function __construct(
        private readonly CaseStateRepositoryInterface $cases,
        private readonly AgentOrchestratorInterface $agents,
        private readonly ToolRegistryInterface $registry,
        private readonly ToolExecutorInterface $executor,
        private readonly MemoryStoreInterface $memory,
        private readonly LLMProviderInterface $models,
        private readonly ModelGateway $budgets,
        private readonly AgentTelemetry $telemetry,
    ) {}

    public function tick(string $workId): void
    {
        $snapshot = DB::table('agent_work')->where('id', $workId)->first();
        if (! $snapshot) {
            return;
        }

        $lease = Str::uuid()->toString();
        $claimed = DB::transaction(function () use ($snapshot, $lease) {
            $case = DB::table('property_cases')->where('id', $snapshot->case_id)->lockForUpdate()->first();
            $work = DB::table('agent_work')->where('id', $snapshot->id)->lockForUpdate()->first();
            if (! $case || ! $work || $work->finished_at || now()->lt($work->available_at) || ($work->leased_until && now()->lt($work->leased_until))) {
                return null;
            }
            if ($case->version !== $work->version || ! in_array($case->status, ['new', 'running'], true)) {
                $this->finish($work->id);

                return null;
            }
            [$tokens, $cost] = $this->budgets->reservations();
            $reason = match (true) {
                $work->step >= config('agentcore.max_steps') => 'step_limit',
                $work->attempts >= config('agentcore.max_attempts') => 'retry_limit',
                $case->reserved_tokens + $tokens > config('agentcore.max_case_tokens'),
                $case->reserved_micros + $cost > config('agentcore.max_case_micros') => 'usage_budget',
                default => null,
            };
            if ($reason) {
                $this->stop($case, $work, $reason);

                return null;
            }
            DB::table('property_cases')->where('id', $case->id)->update([
                'reserved_tokens' => $case->reserved_tokens + $tokens, 'reserved_micros' => $case->reserved_micros + $cost,
            ]);
            DB::table('agent_work')->where('id', $work->id)->update([
                'lease' => $lease, 'leased_until' => now()->addSeconds(60), 'attempts' => $work->attempts + 1,
            ]);

            return [$case, $work];
        }, 3);
        if (! $claimed) {
            return;
        }
        [$case, $work] = $claimed;

        $context = $this->memory->context($case);
        $options = $this->availableTools($case, json_decode($case->state, true, flags: JSON_THROW_ON_ERROR));
        $offered = array_column($options, 'name');
        try {
            $decision = $this->telemetry->span('agent.model', ['agent.role' => $case->active_agent, 'case.id' => $case->id],
                fn () => $this->models->decide($context, $options));
        } catch (ProviderUnavailable) {
            $this->defer($workId, $lease, (int) $work->attempts);
            Log::warning('model_unavailable', ['case_id' => $case->id, 'work_id' => $workId]);

            return;
        }

        DB::transaction(function () use ($case, $work, $lease, $decision, $offered) {
            $current = $this->cases->scoped($case->tenant_id, $case->id, true);
            $item = DB::table('agent_work')->where('id', $work->id)->lockForUpdate()->first();
            if (! $item || $item->lease !== $lease || $item->finished_at || now()->gte($item->leased_until)) {
                return;
            }
            if ($current->version !== $work->version) {
                $this->checkpoint($current, $work->id, $case->active_agent, $decision, new ToolResult([], outcome: 'stale'));
                $this->finish($work->id);

                return;
            }

            $state = json_decode($current->state, true, flags: JSON_THROW_ON_ERROR);
            $fingerprint = hash('sha256', CaseRepository::json([$decision->tool, $decision->arguments]));
            $recent = $state['recent_decisions'] ?? [];
            $repeats = count(array_keys($recent, $fingerprint, true));
            $result = match (true) {
                $repeats >= 2 => new ToolResult($state, ['reason' => 'decision_loop'], ['status' => 'escalated'], false, 'loop_detected'),
                ! in_array($decision->tool, $offered, true) => new ToolResult($state, ['reason' => 'tool_was_not_offered'], outcome: 'denied'),
                default => $this->executor->execute($current, $decision, $work->id),
            };
            $state = $result->state;
            $tool = $this->registry->get($decision->tool)?->name() ?? 'unregistered';
            $state['recent_decisions'] = array_slice([...$recent, $fingerprint], -8);
            $state['last_result'] = ['tool' => $tool, 'outcome' => $result->outcome, 'data' => $result->data];
            $state['result_history'] = array_slice([...($state['result_history'] ?? []), $state['last_result']], -4);
            if ($result->outcome === 'applied') {
                $state['completed_actions'][$tool] = true;
                if ($tool === 'checkContractorAvailability' && ($result->data['available'] ?? false)) {
                    $state['tested_contractor'] = $decision->arguments->contractor_id;
                }
            }

            $this->checkpoint($current, $work->id, $case->active_agent, $decision, $result);
            $fields = $result->fields + ['status' => 'running'];
            $this->cases->advance($current, 'agent.decision', $state, $fields, [
                'work_id' => $work->id, 'agent' => $case->active_agent, 'tool' => $tool, 'outcome' => $result->outcome,
                'status' => $fields['status'], 'attempt' => $item->attempts,
            ], $result->continue ? $work->step + 1 : null);
            $this->finish($work->id);
        }, 3);
    }

    private function availableTools(object $case, array $state): array
    {
        $available = $this->registry->forAgent($this->agents->agent($case->active_agent));
        $last = $state['last_result'] ?? [];

        return array_values(array_filter($available, static function (array $tool) use ($last): bool {
            if ($tool['name'] !== ($last['tool'] ?? null)) {
                return true;
            }
            $outcome = $last['outcome'] ?? null;
            $redundantRead = $outcome === 'applied' && $tool['risk'] === 'read' && $tool['parameters']['required'] === [];

            return $outcome !== 'unchanged' && ! $redundantRead;
        }));
    }

    private function defer(string $work, string $lease, int $previousAttempts): void
    {
        DB::table('agent_work')->where('id', $work)->where('lease', $lease)->whereNull('finished_at')->update([
            'lease' => null, 'leased_until' => null, 'available_at' => now()->addSeconds(2 ** ($previousAttempts + 1) + random_int(0, 3)),
        ]);
    }

    private function stop(object $case, object $work, string $reason): void
    {
        $state = json_decode($case->state, true, flags: JSON_THROW_ON_ERROR);
        $this->cases->advance($case, 'agent.limit_reached', $state, ['status' => 'escalated'], ['reason' => $reason, 'work_id' => $work->id], null);
        $this->finish($work->id);
    }

    private function checkpoint(object $case, string $work, string $agent, Decision $decision, ToolResult $result): void
    {
        DB::table('agent_checkpoints')->insert([
            'work_id' => $work, 'case_id' => $case->id, 'agent' => $agent,
            'tool' => $this->registry->get($decision->tool)?->name() ?? 'unregistered',
            'outcome' => $result->outcome, 'result' => CaseRepository::json($result->data),
            'latency_ms' => $decision->latencyMs, 'tokens' => $decision->tokens, 'cost_micros' => $decision->costMicros,
            'provider' => $decision->provider, 'created_at' => now(),
        ]);
    }

    private function finish(string $work): void
    {
        DB::table('agent_work')->where('id', $work)->update(['finished_at' => now(), 'lease' => null, 'leased_until' => null]);
    }
}
