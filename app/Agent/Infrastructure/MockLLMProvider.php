<?php

namespace App\Agent\Infrastructure;

use App\Agent\Application\LLMProviderInterface;
use App\Agent\Domain\CaseState;
use App\Agent\Domain\Decision;

final class MockLLMProvider implements LLMProviderInterface
{
    public function decide(array $context, array $tools): Decision
    {
        $state = $context['state'];
        $last = $state['last_result'] ?? [];
        $observations = $state['observations'];
        $slot = $observations[($state['reschedule_requested'] ?? false) ? 'customer_reschedule' : 'customer_detail']['starts_at'] ?? null;
        $decision = match ($context['agent']) {
            'supervisor' => match (true) {
                ($state['last_approval'] ?? null) === 'rejected' => ['escalateCase'],
                ($state['completion_verified'] ?? false) => ['closeCase'],
                CaseState::hasCompletionEvidence($state) => $this->delegate('quality', 'Verify the completion evidence'),
                ($observations['work_report']['outcome'] ?? null) === 'incomplete',
                ($observations['customer_confirmation']['outcome'] ?? null) === 'disputed' => ['escalateCase'],
                isset($state['appointment']) && empty($state['reschedule_requested']) => ! empty($state['communications']['contactCustomer'])
                    ? ['waitForEvent'] : $this->delegate('customer', 'Notify the customer of the approved appointment'),
                isset($state['contractor_id']) && ($state['contractor_response'] ?? null) === 'accepted' => $slot !== null
                    && ($observations['contractor_reply']['starts_at'] ?? null) === $slot
                    ? $this->delegate('scheduling', 'Reserve the agreed slot') : ['waitForEvent'],
                isset($state['contractor_id']) => ['waitForEvent'],
                ($state['delegation_result']['outcome'] ?? null) === 'blocked' => ['escalateCase'],
                empty($state['completed_actions']['getPropertyDetails']) => ['getPropertyDetails'],
                default => $this->delegate('contractor', 'Find and contact an eligible contractor'),
            },
            'contractor' => match (true) {
                ! empty($state['contractor_contacted']) => ['returnTask', ['outcome' => 'done']],
                ($last['tool'] ?? null) === 'findAvailableContractors' => isset($last['data']['contractors'][0]['id'])
                    ? ['checkContractorAvailability', ['contractor_id' => $last['data']['contractors'][0]['id']]]
                    : ['returnTask', ['outcome' => 'blocked']],
                ($last['tool'] ?? null) === 'checkContractorAvailability' && ($last['data']['available'] ?? false) => ['calculateEstimatedCost', ['contractor_id' => $state['tested_contractor']]],
                ($last['tool'] ?? null) === 'calculateEstimatedCost' => ($last['data']['estimated_cents'] ?? PHP_INT_MAX) <= config('agentcore.max_appointment_cents')
                    ? ['contactContractor', ['contractor_id' => $state['tested_contractor']]]
                    : ['returnTask', ['outcome' => 'blocked']],
                ($last['outcome'] ?? null) === 'denied' => ['returnTask', ['outcome' => 'blocked']],
                default => ['findAvailableContractors'],
            },
            'scheduling' => match (true) {
                ($state['last_approval'] ?? null) === 'rejected', ($last['outcome'] ?? null) === 'denied' => ['escalateCase'],
                isset($state['appointment']) && empty($state['reschedule_requested']) => ['returnTask', ['outcome' => 'done']],
                $slot !== null => [isset($state['appointment']) ? 'rescheduleAppointment' : 'scheduleAppointment', ['starts_at' => $slot]],
                default => ['waitForEvent'],
            },
            'customer' => isset($state['communications']['contactCustomer']) ? ['returnTask', ['outcome' => 'done']] : ['contactCustomer'],
            'quality' => ($last['tool'] ?? null) === 'verifyTaskCompletion' ? ['returnTask', ['outcome' => 'done']] : ['verifyTaskCompletion'],
            default => ['returnTask', ['outcome' => 'done']],
        };

        return new Decision($decision[0], (object) ($decision[1] ?? []));
    }

    private function delegate(string $agent, string $objective): array
    {
        return ['delegateTask', ['agent' => $agent, 'objective' => $objective]];
    }
}
