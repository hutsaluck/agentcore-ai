<?php

namespace App\Http\Controllers;

use App\Agent\Application\AgentOrchestratorInterface;
use App\Agent\Application\CaseActions;
use App\Agent\Application\ToolRegistryInterface;
use App\Agent\Domain\CaseState;
use App\Agent\Infrastructure\CaseRepository;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class WorkspaceController extends Controller
{
    private const CASE_FIELDS = ['id', 'title', 'case_type', 'status', 'priority', 'active_agent', 'version', 'created_at', 'updated_at'];

    public function page(Request $request, string $view = 'dashboard'): Response
    {
        return Inertia::render('Workspace', [
            'view' => $view, 'name' => $request->user()->name, 'userId' => $request->user()->id,
            'canManageMembers' => Gate::allows('manage-members'),
            'canOperate' => Gate::allows('operate-cases'), 'canApprove' => Gate::allows('decide-approval'),
            'provider' => config('agentcore.provider'), 'telephony' => config('agentcore.telephony.mode'),
            'tenant' => $this->tenant($request),
            'reverbKey' => config('broadcasting.default') === 'reverb' ? config('broadcasting.connections.reverb.key') : null,
        ]);
    }

    public function overview(Request $request, AgentOrchestratorInterface $agents, ToolRegistryInterface $tools): JsonResponse
    {
        $tenant = $this->tenant($request);
        $cases = DB::table('property_cases')->where('tenant_id', $tenant);
        $checkpoints = $this->related('agent_checkpoints', $tenant);
        $calls = DB::table('call_sessions')->where('tenant_id', $tenant);
        $stats = (clone $checkpoints)->selectRaw('COUNT(*) AS steps, SUM(tokens) AS tokens, SUM(cost_micros) AS cost, AVG(latency_ms) AS latency')
            ->first();
        $statuses = (clone $cases)->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $agentsActive = (clone $cases)->whereIn('status', ['new', 'running', 'waiting', 'approval', 'paused'])
            ->selectRaw('active_agent, COUNT(*) AS total')->groupBy('active_agent')->pluck('total', 'active_agent');
        $days = now()->startOfDay()->subDays(6);
        $activity = $this->related('case_events', $tenant)->where('case_events.created_at', '>=', $days)
            ->selectRaw('CAST(case_events.created_at AS DATE) AS day, COUNT(*) AS total')
            ->groupByRaw('CAST(case_events.created_at AS DATE)')->pluck('total', 'day');

        return response()->json([
            'metrics' => [
                'active' => (int) (clone $cases)->whereNotIn('status', CaseState::TERMINAL)->count(),
                'closed' => (int) ($statuses['closed'] ?? 0), 'steps' => (int) $stats->steps,
                'calls' => (clone $calls)->count(), 'tokens' => (int) $stats->tokens, 'cost' => (int) $stats->cost,
                'latency' => round((float) $stats->latency, 1),
                'errors' => (clone $checkpoints)->whereIn('agent_checkpoints.outcome', ['denied', 'loop_detected'])->count(),
                'success' => (clone $checkpoints)->where('agent_checkpoints.outcome', 'applied')->count(),
            ],
            'statuses' => $statuses,
            'activity' => array_map(fn ($offset) => [
                'day' => $days->copy()->addDays($offset)->format('D'),
                'count' => (int) ($activity[$days->copy()->addDays($offset)->toDateString()] ?? 0),
            ], range(0, 6)),
            'recent' => (clone $cases)->latest('updated_at')->orderBy('id')->limit(5)->get(self::CASE_FIELDS),
            'agents' => array_map(fn (string $name) => [
                'name' => $name, 'cases' => (int) ($agentsActive[$name] ?? 0),
                'tools' => array_column($tools->forAgent($agents->agent($name)), 'name'),
            ], CaseState::AGENTS),
        ]);
    }

    public function cases(Request $request): JsonResponse
    {
        $input = $request->validate(['status' => ['nullable', Rule::in(['new', 'running', 'waiting', 'approval', 'escalated', 'paused', 'cancelled', 'closed'])]]);
        $query = DB::table('property_cases')->where('tenant_id', $this->tenant($request));
        if (! empty($input['status'])) {
            $query->where('status', $input['status']);
        }

        return response()->json($query->latest('created_at')->orderBy('id')->cursorPaginate(30, self::CASE_FIELDS));
    }

    public function directory(Request $request): JsonResponse
    {
        $rows = DB::table('directory')->where('tenant_id', $this->tenant($request))->whereIn('kind', ['customer', 'property'])
            ->orderBy('label')->limit(100)->get(['id', 'kind', 'label', 'details']);

        return response()->json($rows->map(fn ($row) => [
            'id' => $row->id, 'kind' => $row->kind, 'label' => $row->label,
            'customer_id' => $row->kind === 'property' ? json_decode($row->details, true)['customer_id'] : null,
        ]));
    }

    public function show(Request $request, string $caseId, CaseRepository $cases): JsonResponse
    {
        $case = $cases->scoped($this->tenant($request), $caseId);
        $state = json_decode($case->state, true, flags: JSON_THROW_ON_ERROR);
        unset($state['agent_memory'], $state['recent_decisions']);
        $readMessages = Gate::allows('operate-cases');
        $messages = $readMessages ? DB::table('case_messages')->where('case_id', $caseId)->latest('id')->limit(25)->get()
            ->map(fn ($row) => ['actor' => $row->actor, 'created_at' => $row->created_at, 'text' => Crypt::decryptString($row->ciphertext)]) : [];

        return response()->json([
            'case' => array_intersect_key((array) $case, array_flip(self::CASE_FIELDS)),
            'state' => $state,
            'events' => DB::table('case_events')->where('case_id', $caseId)->latest('version')->limit(80)->get(['version', 'kind', 'data', 'created_at'])
                ->map(fn ($row) => [...(array) $row, 'data' => array_diff_key(json_decode($row->data, true), ['fingerprint' => true])]),
            'steps' => DB::table('agent_checkpoints')->where('case_id', $caseId)->latest('created_at')->orderByDesc('work_id')->limit(80)->get()
                ->map(fn ($row) => [...(array) $row, 'result' => json_decode($row->result, true)]),
            'messages' => $messages,
            'deliveries' => DB::table('telephony_dispatches')->where('case_id', $caseId)->latest('created_at')->limit(15)->get(['kind', 'status', 'created_at']),
            'communications' => DB::table('communications')->where('case_id', $caseId)->latest('created_at')->limit(30)->get(['kind', 'recipient', 'status', 'created_at']),
        ]);
    }

    public function store(Request $request, CaseRepository $cases): JsonResponse
    {
        Gate::authorize('operate-cases');
        $input = $request->validate([
            'title' => 'required|string|max:160', 'customer_id' => 'required|uuid', 'property_id' => 'required|uuid',
            'case_type' => ['required', Rule::in(['heating', 'plumbing', 'electrical'])], 'priority' => ['required', Rule::in(['normal', 'high'])],
        ]);
        [$case, $created] = $cases->open($this->tenant($request), $input['title'], $input['customer_id'], $input['property_id'], $input['case_type'], $input['priority']);

        $response = response()->json(['id' => $case->id, 'created' => $created], $created ? 201 : 200);

        return $created ? $response->header('Location', '/api/v1/cases/'.$case->id) : $response;
    }

    public function signal(Request $request, string $caseId, CaseActions $actions): JsonResponse
    {
        Gate::authorize('operate-cases');
        $input = $request->validate([
            'kind' => ['required', Rule::in(CaseState::SIGNALS)], 'message' => 'nullable|string|max:1000',
            'key' => 'required|uuid', 'starts_at' => ['nullable', 'date_format:Y-m-d\TH:i:sP'],
            'contractor_id' => 'required_if:kind,contractor_reply,work_report|nullable|uuid',
            'outcome' => ['nullable', 'string', 'max:16'],
        ]);
        $outcomes = match ($input['kind']) {
            'contractor_reply' => ['accepted', 'declined', 'no_response'],
            'work_report' => ['completed', 'incomplete'],
            'customer_confirmation' => ['confirmed', 'disputed'],
            default => [null],
        };
        abort_unless(in_array($input['outcome'] ?? null, $outcomes, true), 422, 'Outcome is invalid.');
        $needsSlot = $input['kind'] === 'customer_reschedule' || ($input['kind'] === 'contractor_reply' && $input['outcome'] === 'accepted');
        abort_if($needsSlot && empty($input['starts_at']), 422, 'A start time is required.');
        $payload = array_intersect_key($input, array_flip(['starts_at', 'contractor_id', 'outcome']));
        $case = $actions->signal($this->tenant($request), $caseId, $input['kind'], $payload, 'signal:'.$input['key'], $input['message'] ?? null);

        return response()->json(['id' => $case->id, 'version' => $case->version], 202);
    }

    public function control(Request $request, string $caseId, CaseActions $actions): JsonResponse
    {
        Gate::authorize('operate-cases');
        $input = $request->validate(['action' => ['required', Rule::in(['pause', 'resume', 'stop'])], 'version' => 'required|integer|min:1']);
        $case = $actions->control($this->tenant($request), $caseId, $input['action'], (int) $input['version'], $request->user()->id);

        return response()->json(['id' => $case->id, 'version' => $case->version], 202);
    }

    public function approvals(Request $request): JsonResponse
    {
        $query = $this->related('approvals', $this->tenant($request));

        return response()->json($query->latest('approvals.created_at')->orderBy('approvals.id')->limit(60)->get([
            'approvals.id', 'approvals.case_id', 'approvals.tool', 'approvals.status', 'approvals.expires_at', 'approvals.arguments', 'property_cases.title',
        ])->map(fn ($row) => [...(array) $row, 'arguments' => json_decode($row->arguments, true)]));
    }

    public function approve(Request $request, string $caseId, string $approvalId, CaseActions $actions): JsonResponse
    {
        Gate::authorize('decide-approval');
        $input = $request->validate(['action' => ['required', Rule::in(['approve', 'reject'])]]);
        $case = $actions->approve($this->tenant($request), $caseId, $approvalId, $input['action'], $request->user()->id);

        return response()->json(['id' => $case->id, 'version' => $case->version], 202);
    }

    public function calls(Request $request): JsonResponse
    {
        return response()->json(DB::table('call_sessions')->where('tenant_id', $this->tenant($request))->latest('created_at')->orderBy('id')->limit(80)
            ->get(['id', 'case_id', 'provider', 'status', 'route', 'created_at']));
    }

    private function tenant(Request $request): string
    {
        $tenant = $request->user()->tenant_id;
        abort_unless(is_string($tenant), 403);

        return $tenant;
    }

    private function related(string $table, string $tenant): Builder
    {
        return DB::table($table)->join('property_cases', 'property_cases.id', '=', $table.'.case_id')->where('property_cases.tenant_id', $tenant);
    }
}
