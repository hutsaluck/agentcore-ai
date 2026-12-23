<?php

namespace App\Agent\Application;

use App\Agent\Domain\CaseState;
use App\Agent\Infrastructure\CaseRepository;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final readonly class CaseActions
{
    public function __construct(private CaseStateRepositoryInterface $cases, private ToolExecutor $tools) {}

    public function signal(string $tenant, string $id, string $kind, array $payload, string $dedupe, ?string $message = null): object
    {
        return DB::transaction(function () use ($tenant, $id, $kind, $payload, $dedupe, $message) {
            $case = $this->cases->scoped($tenant, $id, true);
            $fingerprint = hash('sha256', CaseRepository::json([$kind, $payload, $message]));
            $previous = DB::table('case_events')->where('case_id', $id)->where('dedupe', $dedupe)->value('data');
            if (is_string($previous)) {
                abort_unless(hash_equals(json_decode($previous, true)['fingerprint'] ?? '', $fingerprint), 409, 'Event key was used for different data.');

                return $case;
            }
            abort_if(in_array($case->status, CaseState::TERMINAL, true), 409, 'Case is terminal.');
            $state = json_decode($case->state, true, flags: JSON_THROW_ON_ERROR);
            if ($kind === 'contractor_reply') {
                abort_unless(isset($state['contractor_id']) && ($payload['contractor_id'] ?? null) === $state['contractor_id'], 409, 'Contractor is not assigned.');
                if (isset($state['appointment']) && empty($state['reschedule_requested'])) {
                    abort_if(($payload['outcome'] ?? null) !== 'accepted', 409, 'Escalate a contractor withdrawal after booking.');
                }
            }
            if (in_array($kind, ['work_report', 'customer_confirmation'], true)) {
                abort_unless(isset($state['appointment']), 409, 'Appointment is missing.');
            }
            if ($kind === 'work_report') {
                abort_unless(($payload['contractor_id'] ?? null) === ($state['contractor_id'] ?? null), 409, 'Contractor is not assigned.');
            }

            if ($message !== null && $message !== '') {
                DB::table('case_messages')->insert([
                    'case_id' => $id, 'actor' => $kind, 'ciphertext' => Crypt::encryptString($message), 'created_at' => now(),
                ]);
            }
            $state = CaseState::signal($state, $kind, $payload);
            $hazard = $kind === 'safety_escalation' || ($message !== null && preg_match(
                '/gas leak|carbon monoxide|sparking outlet|active fire|витік газу|запах газу|чадний газ|пожежа/iu',
                $message,
            ) === 1);
            if ($hazard) {
                $state['safety_review'] = true;
            }
            $state['recent_decisions'] = [];
            $status = match (true) {
                $hazard, $case->status === 'escalated' => 'escalated',
                $case->status === 'paused' => 'paused',
                default => 'running',
            };
            $this->supersedeApprovals($id);

            return $this->cases->advance($case, 'participant.'.$kind, $state, ['status' => $status, 'active_agent' => 'supervisor'],
                ['signal' => $kind, 'fingerprint' => $fingerprint, 'safety_review' => $hazard], $status === 'running' ? 0 : null, $dedupe);
        }, 3);
    }

    public function control(string $tenant, string $id, string $action, int $version, int $actor): object
    {
        return DB::transaction(function () use ($tenant, $id, $action, $version, $actor) {
            $case = $this->cases->scoped($tenant, $id, true);
            abort_unless($case->version === $version && ! in_array($case->status, CaseState::TERMINAL, true), 409, 'Case changed or is terminal.');
            abort_if($case->status === 'approval' && $action === 'resume', 409, 'Decide the pending approval.');
            $state = json_decode($case->state, true, flags: JSON_THROW_ON_ERROR);
            $state['recent_decisions'] = [];
            if ($action === 'resume') {
                unset($state['safety_review']);
            }
            $status = match ($action) {
                'pause' => 'paused', 'resume' => 'running', 'stop' => 'cancelled',
                default => abort(422, 'Unsupported case control.'),
            };
            $fields = ['status' => $status];
            if ($action === 'stop') {
                $fields['open_key'] = null;
                DB::table('appointments')->where('case_id', $id)->delete();
            }
            $this->supersedeApprovals($id);

            return $this->cases->advance($case, 'operator.'.$action, $state, $fields, ['actor' => $actor], $action === 'resume' ? 0 : null);
        }, 3);
    }

    public function approve(string $tenant, string $id, string $approvalId, string $action, int $actor): object
    {
        return DB::transaction(function () use ($tenant, $id, $approvalId, $action, $actor) {
            $case = $this->cases->scoped($tenant, $id, true);
            $approval = DB::table('approvals')->where('case_id', $id)->where('id', $approvalId)->lockForUpdate()->first();
            abort_if(! $approval, 404);
            abort_unless($case->status === 'approval' && $approval->status === 'pending' && $approval->case_version === $case->version
                && now()->lt($approval->expires_at), 409, 'Approval is no longer current.');

            $outcome = $action === 'approve' ? 'approved' : 'rejected';
            $state = json_decode($case->state, true, flags: JSON_THROW_ON_ERROR);
            $data = [];
            if ($outcome === 'approved') {
                $result = $this->tools->approved($case, $approval);
                $state = $result->state;
                $data = $result->data;
                if ($result->outcome !== 'applied') {
                    $outcome = 'blocked';
                }
            }
            $status = $outcome === 'blocked' ? 'escalated' : 'running';
            $state['last_approval'] = $outcome;
            $state['last_result'] = ['tool' => $approval->tool, 'outcome' => $outcome, 'data' => $data];
            $state['recent_decisions'] = [];
            DB::table('approvals')->where('id', $approvalId)->update(['status' => $outcome, 'decided_by' => $actor, 'updated_at' => now()]);

            return $this->cases->advance($case, 'approval.'.$outcome, $state, ['status' => $status], [
                'tool' => $approval->tool, 'approval_id' => $approvalId, 'actor' => $actor, 'result' => $data,
            ], $status === 'running' ? 0 : null);
        }, 3);
    }

    public function expireApprovals(): void
    {
        $expired = DB::table('approvals')->join('property_cases', 'property_cases.id', '=', 'approvals.case_id')
            ->where('approvals.status', 'pending')->where('approvals.expires_at', '<=', now())
            ->orderBy('approvals.expires_at')->limit(100)
            ->get(['approvals.id', 'approvals.case_id', 'approvals.case_version', 'property_cases.tenant_id']);

        foreach ($expired as $item) {
            DB::transaction(function () use ($item) {
                $case = $this->cases->scoped($item->tenant_id, $item->case_id, true);
                if ($case->status !== 'approval' || $case->version !== $item->case_version) {
                    return;
                }
                $updated = DB::table('approvals')->where('id', $item->id)->where('status', 'pending')
                    ->update(['status' => 'expired', 'updated_at' => now()]);
                if ($updated === 1) {
                    $state = json_decode($case->state, true, flags: JSON_THROW_ON_ERROR);
                    $this->cases->advance($case, 'approval.expired', $state, ['status' => 'escalated'], ['approval_id' => $item->id], null);
                }
            }, 3);
        }
    }

    private function supersedeApprovals(string $caseId): void
    {
        DB::table('approvals')->where('case_id', $caseId)->where('status', 'pending')->update(['status' => 'superseded', 'updated_at' => now()]);
    }
}
