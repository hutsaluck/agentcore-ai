<?php

namespace App\Agent\Infrastructure;

use App\Agent\Application\AgentInterface;
use App\Agent\Application\AgentOrchestratorInterface;
use App\Agent\Application\RegisteredTool;
use App\Agent\Application\ToolInterface;
use App\Agent\Application\ToolRegistryInterface;
use App\Agent\Domain\CaseState;
use App\Agent\Domain\ToolResult;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class PropertyTools implements ToolRegistryInterface
{
    /** @var array<string, ToolInterface> */
    private array $tools = [];

    public function __construct(private readonly AgentOrchestratorInterface $agents)
    {
        $id = ['type' => 'string', 'format' => 'uuid'];
        $text = ['type' => 'string', 'minLength' => 1, 'maxLength' => 160];
        $time = ['type' => 'string', 'format' => 'date-time'];
        $enum = fn (array $values) => ['type' => 'string', 'enum' => $values];

        $this->add('findCustomer', 'Identify the customer scoped to this case.', 'read', [], fn ($c, $s) => $this->lookup($c, $s, 'customer'));
        $this->add('getCustomerDetails', 'Read the case customer profile without contact details.', 'read', [], fn ($c, $s) => $this->lookup($c, $s, 'customer'));
        $this->add('getPropertyDetails', 'Read the linked property profile.', 'read', [], fn ($c, $s) => $this->lookup($c, $s, 'property'));
        $this->add('getCaseState', 'Refresh case status and priority.', 'read', [], fn ($c, $s) => new ToolResult($s, ['status' => $c->status, 'priority' => $c->priority]));
        $this->add('createCase', 'Reuse the current open case for this property and issue.', 'read', [], fn ($c, $s) => new ToolResult($s, ['case_id' => $c->id, 'created' => false]));
        $this->add('updateCase', 'Classify operational priority.', 'write', ['priority' => $enum(['normal', 'high'])], fn ($c, $s, $a) => $c->priority === $a['priority']
            ? new ToolResult($s, ['priority' => $c->priority], outcome: 'unchanged')
            : new ToolResult($s, ['priority' => $a['priority']], ['priority' => $a['priority']]));
        $this->add('addCaseNote', 'Keep a short note for the active agent.', 'write', ['note' => $text], function ($c, $s, $a) {
            $s['agent_memory'][$c->active_agent] = array_slice([...($s['agent_memory'][$c->active_agent] ?? []), $a['note']], -4);

            return new ToolResult($s, ['stored' => true]);
        });
        $this->add('searchKnowledgeBase', 'Read the maintenance clarification and escalation checklist.', 'read', [], fn ($c, $s) => new ToolResult($s, [
            'version' => 'maintenance-1', 'guidance' => 'Confirm issue, identify property, obtain schedule acceptance and require evidence from contractor and customer before closure.',
        ]));
        $this->add('findAvailableContractors', 'List tenant contractors with the relevant trade and current availability.', 'read', [], function ($c, $s) {
            $eligible = DB::table('directory')->where('tenant_id', $c->tenant_id)->where('kind', 'contractor')
                ->whereNotIn('id', $s['declined_contractors'] ?? [])->orderBy('label')->limit(30)->get()
                ->filter(fn ($row) => $this->eligible($row, $c->case_type))
                ->map(fn ($row) => ['id' => $row->id, 'label' => $row->label])->values()->all();

            return new ToolResult($s, ['contractors' => $eligible]);
        });
        $this->add('checkContractorAvailability', 'Check a contractor and optionally use a prior result to choose another.', 'read', ['contractor_id' => $id], fn ($c, $s, $a) => new ToolResult($s, ['available' => (bool) $this->contractor($c, $a['contractor_id'], $s)]));
        $this->add('calculateEstimatedCost', 'Read the estimated cost for the selected contractor in USD cents.', 'read', ['contractor_id' => $id], function ($c, $s, $a) {
            $row = $this->contractor($c, $a['contractor_id'], $s) ?? throw new DomainException('Contractor unavailable');

            return new ToolResult($s, ['estimated_cents' => (int) json_decode($row->details, true)['estimated_cents']]);
        });
        $this->add('contactContractor', 'Request acceptance from a tenant contractor in the sandbox.', 'communication', ['contractor_id' => $id], function ($c, $s, $a, $work) {
            if (isset($s['contractor_id']) || ! $this->contractor($c, $a['contractor_id'], $s)) {
                throw new DomainException('Contractor request already active or unavailable');
            }

            $s['contractor_id'] = $a['contractor_id'];
            $s['contractor_contacted'] = true;
            unset($s['contractor_response']);
            $s['participants']['contractor'] = $a['contractor_id'];

            return $this->communication($c, $s, $work, 'contactContractor', 'contractor');
        });

        foreach (['contactCustomer', 'sendSMS', 'sendEmail', 'initiatePhoneCall', 'transferCall', 'updateCRM'] as $name) {
            $this->add($name, 'Record a sandbox '.Str::headline($name).' request for this case.', 'communication', [],
                fn ($c, $s, $a, $work) => $this->communication($c, $s, $work, $name, 'customer'));
        }

        $this->add('scheduleAppointment', 'Request approval to reserve a contractor slot after both participants accept it.', 'commitment', ['starts_at' => $time],
            fn ($c, $s, $a) => $this->schedule($c, $s, $a['starts_at'], false));
        $this->add('rescheduleAppointment', 'Request approval to move an appointment to a newly accepted slot.', 'commitment', ['starts_at' => $time],
            fn ($c, $s, $a) => $this->schedule($c, $s, $a['starts_at'], true));
        $this->add('requestHumanApproval', 'Request a human review of an unresolved case.', 'sensitive', [], fn ($c, $s) => new ToolResult($s, ['reviewed' => true]));
        $this->add('escalateCase', 'Route the case to a human for review.', 'write', [], fn ($c, $s) => new ToolResult($s, [], ['status' => 'escalated'], false));
        $this->add('waitForEvent', 'Checkpoint and wait until a participant event arrives.', 'write', [], fn ($c, $s) => new ToolResult($s, [], ['status' => 'waiting'], false));
        $this->add('delegateTask', 'Assign a scoped objective to a specialist.', 'write', [
            'agent' => $enum(array_slice(CaseState::AGENTS, 1)), 'objective' => $text,
        ], fn ($c, $s, $a) => new ToolResult($this->agents->handoff($s, $c->active_agent, $a['agent'], $a['objective']), ['to' => $a['agent']], ['active_agent' => $a['agent']]));
        $this->add('returnTask', 'Return the delegated task outcome to the supervisor.', 'write', [
            'outcome' => $enum(['done', 'blocked', 'needs_input']),
        ], fn ($c, $s, $a) => new ToolResult($this->agents->returnResult($s, $c->active_agent, $a['outcome']), ['outcome' => $a['outcome']], ['active_agent' => 'supervisor']));
        $this->add('verifyTaskCompletion', 'Verify that contractor report and customer confirmation agree.', 'write', [], function ($c, $s) {
            $s['completion_verified'] = CaseState::hasCompletionEvidence($s);

            return new ToolResult($s, ['verified' => $s['completion_verified']]);
        });
        $this->add('closeCase', 'Close a verified completed case.', 'write', [],
            fn ($c, $s) => new ToolResult($s, ['closed' => true], ['status' => 'closed', 'open_key' => null], false));
    }

    public function get(string $name): ?ToolInterface
    {
        return $this->tools[$name] ?? null;
    }

    public function forAgent(AgentInterface $agent): array
    {
        return array_values(array_map(fn (ToolInterface $tool) => $tool->specification(),
            array_filter($this->tools, fn (ToolInterface $tool) => $agent->permits($tool->name()))));
    }

    private function add(string $name, string $description, string $risk, array $properties, \Closure $handler): void
    {
        $this->tools[$name] = new RegisteredTool($name, $description, $risk, $properties, $handler);
    }

    private function lookup(object $case, array $state, string $kind): ToolResult
    {
        $row = DB::table('directory')->where('tenant_id', $case->tenant_id)->where('kind', $kind)
            ->where('id', $kind === 'customer' ? $case->customer_id : $case->property_id)->first();

        return new ToolResult($state, $row ? ['id' => $row->id, 'label' => $row->label] : ['found' => false]);
    }

    private function eligible(object $row, string $type): bool
    {
        $details = json_decode($row->details, true);

        return ($details['available'] ?? false) && in_array($type, $details['trades'] ?? [], true);
    }

    private function contractor(object $case, string $id, array $state): ?object
    {
        $row = DB::table('directory')->where('tenant_id', $case->tenant_id)->where('kind', 'contractor')->where('id', $id)->first();

        return $row && $this->eligible($row, $case->case_type) && ! in_array($id, $state['declined_contractors'] ?? [], true) ? $row : null;
    }

    private function communication(object $case, array $state, string $work, string $kind, string $recipient): ToolResult
    {
        DB::table('communications')->insert([
            'id' => $work, 'case_id' => $case->id, 'kind' => $kind, 'recipient' => $recipient,
            'status' => 'simulated', 'created_at' => now(),
        ]);
        if ($kind === 'initiatePhoneCall') {
            DB::table('call_sessions')->insert([
                'id' => Str::uuid()->toString(), 'tenant_id' => $case->tenant_id, 'case_id' => $case->id,
                'provider' => 'mock', 'reference' => $work, 'status' => 'completed',
                'route' => 'customer', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $state['communications'][$kind] = true;

        return new ToolResult($state, ['status' => 'simulated', 'recipient' => $recipient]);
    }

    private function schedule(object $case, array $state, string $requested, bool $move): ToolResult
    {
        $contractor = $this->contractor($case, $state['contractor_id'] ?? '', $state);
        $observations = $state['observations'];
        $proposed = $observations[$move ? 'customer_reschedule' : 'customer_detail']['starts_at'] ?? null;
        $accepted = $observations['contractor_reply']['starts_at'] ?? null;
        $date = CarbonImmutable::parse($requested)->utc();
        if (! $contractor || ! $proposed || ! $accepted || $date->isPast()
            || $date->greaterThan(now()->addDays(60))
            || ! $date->equalTo(CarbonImmutable::parse($proposed))
            || ! $date->equalTo(CarbonImmutable::parse($accepted))
            || ($state['contractor_response'] ?? null) !== 'accepted'
            || $move !== isset($state['appointment'])) {
            throw new DomainException('Appointment evidence or date invalid');
        }

        DB::table('directory')->where('tenant_id', $case->tenant_id)->where('id', $contractor->id)->lockForUpdate()->first();
        $start = $date->format('Y-m-d H:i:s');
        $conflict = DB::table('appointments')->where('contractor_id', $contractor->id)->where('starts_at', $start)->where('case_id', '!=', $case->id)->exists();
        if ($conflict) {
            throw new DomainException('Contractor slot already reserved');
        }

        $values = ['contractor_id' => $contractor->id, 'starts_at' => $start];
        if ($move) {
            DB::table('appointments')->where('case_id', $case->id)->update($values);
        } else {
            DB::table('appointments')->insert($values + ['id' => Str::uuid()->toString(), 'case_id' => $case->id]);
        }
        $state['appointment'] = $date->toIso8601String();
        if ($move) {
            unset($state['communications']['contactCustomer']);
        }
        $state['reschedule_requested'] = false;
        $state['completion_verified'] = false;
        unset($state['observations']['work_report'], $state['observations']['customer_confirmation']);

        return new ToolResult($state, ['starts_at' => $state['appointment']]);
    }
}
