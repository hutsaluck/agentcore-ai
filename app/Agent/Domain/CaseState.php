<?php

namespace App\Agent\Domain;

final class CaseState
{
    public const AGENTS = ['supervisor', 'customer', 'contractor', 'scheduling', 'telephony', 'quality'];

    public const TERMINAL = ['closed', 'cancelled'];

    public const SIGNALS = [
        'customer_detail', 'contractor_reply', 'customer_reschedule', 'work_report',
        'customer_confirmation', 'safety_escalation',
    ];

    public static function initial(): array
    {
        return [
            'objectives' => ['Resolve the reported maintenance issue'],
            'participants' => [],
            'completed_actions' => [],
            'pending_actions' => [],
            'external_references' => [],
            'observations' => [],
            'completion_verified' => false,
        ];
    }

    public static function signal(array $state, string $kind, array $payload): array
    {
        $state['observations'][$kind] = $payload;

        if ($kind === 'contractor_reply') {
            $state['contractor_response'] = $payload['outcome'];
            if ($payload['outcome'] !== 'accepted') {
                $state['declined_contractors'][] = $state['contractor_id'];
                unset($state['contractor_id'], $state['contractor_contacted']);
            }
        }

        if ($kind === 'customer_reschedule') {
            $state['reschedule_requested'] = true;
            $state['completion_verified'] = false;
        }

        if (in_array($kind, ['work_report', 'customer_confirmation'], true)) {
            $state['completion_verified'] = false;
        }

        return $state;
    }

    public static function hasCompletionEvidence(array $state): bool
    {
        return isset($state['appointment'])
            && ! ($state['reschedule_requested'] ?? false)
            && ($state['observations']['work_report']['outcome'] ?? null) === 'completed'
            && ($state['observations']['customer_confirmation']['outcome'] ?? null) === 'confirmed';
    }
}
