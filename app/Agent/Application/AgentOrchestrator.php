<?php

namespace App\Agent\Application;

use App\Agent\Domain\CaseState;
use DomainException;

final class AgentOrchestrator implements AgentOrchestratorInterface
{
    public function agent(string $name): AgentInterface
    {
        $shared = ['getCaseState', 'searchKnowledgeBase', 'addCaseNote', 'waitForEvent', 'escalateCase'];
        $tools = match ($name) {
            'supervisor' => ['findCustomer', 'getCustomerDetails', 'getPropertyDetails', 'createCase', 'updateCase', 'delegateTask', 'requestHumanApproval', 'closeCase', 'verifyTaskCompletion'],
            'customer' => ['getCustomerDetails', 'contactCustomer', 'sendSMS', 'sendEmail', 'updateCRM', 'returnTask'],
            'contractor' => ['findAvailableContractors', 'checkContractorAvailability', 'calculateEstimatedCost', 'contactContractor', 'returnTask'],
            'scheduling' => ['scheduleAppointment', 'rescheduleAppointment', 'checkContractorAvailability', 'returnTask'],
            'telephony' => ['initiatePhoneCall', 'transferCall', 'returnTask'],
            'quality' => ['verifyTaskCompletion', 'returnTask'],
            default => throw new DomainException('Unknown agent profile'),
        };

        return new AgentProfile($name, [...$shared, ...$tools]);
    }

    public function handoff(array $state, string $source, string $target, string $objective): array
    {
        if ($source !== 'supervisor' || $target === $source || ! in_array($target, CaseState::AGENTS, true)) {
            throw new DomainException('Invalid delegation');
        }

        $state['pending_actions'] = [['agent' => $target, 'objective' => $objective]];
        unset($state['agent_memory'][$target]);

        return $state;
    }

    public function returnResult(array $state, string $source, string $outcome): array
    {
        if (($state['pending_actions'][0]['agent'] ?? null) !== $source) {
            throw new DomainException('Missing delegation contract');
        }

        $state['delegation_result'] = ['agent' => $source, 'outcome' => $outcome];
        $state['pending_actions'] = [];

        return $state;
    }
}
