<?php

namespace App\Agent\Infrastructure;

use App\Agent\Application\EvaluationInterface;
use Illuminate\Support\Facades\DB;

final class CaseEvaluator implements EvaluationInterface
{
    public function assess(string $caseId, array $expectation): array
    {
        $case = DB::table('property_cases')->where('id', $caseId)->first();
        if (! $case) {
            throw new \InvalidArgumentException('Case not found.');
        }

        $steps = DB::table('agent_checkpoints')->join('agent_work', 'agent_work.id', '=', 'agent_checkpoints.work_id')
            ->where('agent_checkpoints.case_id', $caseId)->orderBy('agent_work.version')
            ->get(['agent_checkpoints.*']);
        $tools = $steps->where('outcome', 'applied')->pluck('tool')->all();
        $required = $expectation['tools'] ?? [];
        $matched = 0;
        foreach ($tools as $tool) {
            if (($required[$matched] ?? null) === $tool) {
                $matched++;
            }
        }
        $statusOk = $case->status === $expectation['status'];
        $denied = $steps->whereIn('outcome', ['denied', 'loop_detected'])->count();
        $passed = $statusOk && $matched === count($required) && $denied <= ($expectation['max_denials'] ?? 0);

        return [
            'passed' => $passed, 'expected_status' => $expectation['status'], 'actual_status' => $case->status,
            'status_match' => $statusOk, 'expected_tools' => count($required), 'matched_tools' => $matched,
            'steps' => $steps->count(), 'applied_steps' => count($tools), 'policy_denials_or_loop_stops' => $denied,
            'escalated' => $case->status === 'escalated', 'mean_model_latency_ms' => $steps->avg('latency_ms'),
            'tokens' => $steps->sum('tokens'), 'estimated_cost_micros' => $steps->sum('cost_micros'),
        ];
    }
}
