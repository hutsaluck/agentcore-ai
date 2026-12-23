<?php

namespace App\Agent\Application;

use App\Agent\Domain\CaseState;
use App\Agent\Domain\Decision;
use App\Agent\Domain\ToolResult;
use App\Agent\Infrastructure\CaseRepository;
use App\Telephony\TwilioDelivery;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Opis\JsonSchema\Validator;

final class ToolExecutor implements GuardrailInterface, PolicyEngineInterface, ToolExecutorInterface
{
    public function __construct(
        private readonly ToolRegistryInterface $registry,
        private readonly AgentOrchestratorInterface $agents,
        private readonly TwilioDelivery $telephony,
    ) {}

    public function valid(ToolInterface $tool, \stdClass $arguments): bool
    {
        $schema = json_decode(CaseRepository::json($tool->specification()['parameters']), flags: JSON_THROW_ON_ERROR);

        return (new Validator)->validate($arguments, $schema)->isValid();
    }

    public function permits(object $case, ToolInterface $tool, array $arguments): bool
    {
        if (! $this->agents->agent($case->active_agent)->permits($tool->name()) || in_array($case->status, CaseState::TERMINAL, true)) {
            return false;
        }
        $state = json_decode($case->state, true, flags: JSON_THROW_ON_ERROR);
        if ($tool->name() === 'closeCase') {
            return ($state['completion_verified'] ?? false) && CaseState::hasCompletionEvidence($state);
        }
        if (in_array($tool->name(), ['scheduleAppointment', 'rescheduleAppointment'], true)) {
            $details = DB::table('directory')->where('tenant_id', $case->tenant_id)->where('kind', 'contractor')
                ->where('id', $state['contractor_id'] ?? null)->value('details');
            $cost = is_string($details) ? (json_decode($details, true)['estimated_cents'] ?? null) : null;

            return is_int($cost) && $cost >= 0 && $cost <= config('agentcore.max_appointment_cents');
        }
        if ($tool->specification()['risk'] === 'communication') {
            if ($this->telephony->liveTool($tool->name())) {
                return empty($state['communications'][$tool->name()]);
            }

            return config('agentcore.telephony.mode') === 'mock'
                && DB::table('communications')->where('case_id', $case->id)->where('created_at', '>=', now()->subHour())->count() < 8
                && ($tool->name() === 'contactContractor' || empty($state['communications'][$tool->name()]));
        }

        return true;
    }

    public function execute(object $case, Decision $decision, string $workId): ToolResult
    {
        $state = json_decode($case->state, true, flags: JSON_THROW_ON_ERROR);
        $tool = $this->registry->get($decision->tool);
        $arguments = (array) $decision->arguments;
        if (! $tool || ! $this->valid($tool, $decision->arguments) || ! $this->permits($case, $tool, $arguments)) {
            return new ToolResult($state, ['reason' => 'policy_or_schema'], outcome: 'denied');
        }
        if ($this->needsApproval($tool)) {
            $id = Str::uuid()->toString();
            DB::table('approvals')->insert([
                'id' => $id, 'case_id' => $case->id, 'case_version' => $case->version + 1,
                'tool' => $tool->name(), 'arguments' => CaseRepository::json($arguments ?: (array) new \stdClass),
                'status' => 'pending', 'expires_at' => now()->addHours(12), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return new ToolResult($state, ['approval_id' => $id], ['status' => 'approval'], false, 'approval_required');
        }

        return $this->apply($case, $tool, $state, $arguments, $workId);
    }

    public function approved(object $case, object $approval): ToolResult
    {
        $state = json_decode($case->state, true, flags: JSON_THROW_ON_ERROR);
        $arguments = (object) json_decode($approval->arguments, true, flags: JSON_THROW_ON_ERROR);
        $tool = $this->registry->get($approval->tool);
        if (! $tool || ! $this->valid($tool, $arguments) || ! $this->permits($case, $tool, (array) $arguments)
            || ! $this->needsApproval($tool)) {
            return new ToolResult($state, ['reason' => 'approval_policy'], outcome: 'denied');
        }

        if ($this->telephony->liveTool($tool->name())) {
            return $this->telephony->enqueue($case, $state, $tool->name(), $approval->id);
        }

        return $this->apply($case, $tool, $state, (array) $arguments, $approval->id);
    }

    private function needsApproval(ToolInterface $tool): bool
    {
        return in_array($tool->specification()['risk'], ['commitment', 'sensitive'], true)
            || $this->telephony->liveTool($tool->name());
    }

    private function apply(object $case, ToolInterface $tool, array $state, array $arguments, string $workId): ToolResult
    {
        try {
            return $tool->run($case, $state, $arguments, $workId);
        } catch (DomainException) {
            return new ToolResult($state, ['reason' => 'business_precondition'], outcome: 'denied');
        }
    }
}
