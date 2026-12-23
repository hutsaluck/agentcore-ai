<?php

namespace App\Agent\Infrastructure;

use App\Agent\Application\MemoryStoreInterface;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class CaseMemory implements MemoryStoreInterface
{
    public function context(object $case): array
    {
        $state = json_decode($case->state, true, flags: JSON_THROW_ON_ERROR);
        $notes = $state['agent_memory'][$case->active_agent] ?? [];
        unset($state['agent_memory']);
        $context = [
            'type' => $case->case_type, 'status' => $case->status, 'priority' => $case->priority,
            'agent' => $case->active_agent, 'state' => $state, 'working_notes' => $notes,
        ];

        if (config('agentcore.share_messages')) {
            $context['untrusted_messages'] = DB::table('case_messages')->where('case_id', $case->id)
                ->latest('id')->limit(4)->get()->map(fn ($message) => [
                    'actor' => $message->actor, 'text' => mb_substr(Crypt::decryptString($message->ciphertext), 0, 400),
                ])->reverse()->values()->all();
        }

        return $context;
    }
}
