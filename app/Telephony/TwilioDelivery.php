<?php

namespace App\Telephony;

use App\Agent\Domain\CaseState;
use App\Agent\Domain\ToolResult;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class TwilioDelivery
{
    public function liveTool(string $tool): bool
    {
        return config('agentcore.telephony.mode') === 'twilio'
            && config('agentcore.telephony.allow_outbound')
            && in_array($tool, ['initiatePhoneCall', 'sendSMS'], true);
    }

    public function enqueue(object $case, array $state, string $tool, string $approvalId): ToolResult
    {
        DB::table('tenants')->where('id', $case->tenant_id)->lockForUpdate()->first();
        $recent = DB::table('telephony_dispatches')->join('property_cases', 'property_cases.id', '=', 'telephony_dispatches.case_id')
            ->where('property_cases.tenant_id', $case->tenant_id)->where('telephony_dispatches.created_at', '>=', now()->subHour())->count();
        if (! $this->liveTool($tool) || $this->number($case, $tool) === null || $recent >= 5
            || DB::table('telephony_dispatches')->where('case_id', $case->id)->where('kind', $tool)->exists()) {
            return new ToolResult($state, ['reason' => 'delivery_policy'], outcome: 'denied');
        }

        DB::table('telephony_dispatches')->insert([
            'id' => $approvalId, 'case_id' => $case->id, 'kind' => $tool,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $state['communications'][$tool] = true;

        return new ToolResult($state, ['dispatch_id' => $approvalId, 'status' => 'pending']);
    }

    public function deliver(string $id): void
    {
        $work = DB::table('telephony_dispatches')->where('id', $id)->first();
        if (! $work || $work->status !== 'pending') {
            return;
        }
        $destination = DB::transaction(function () use ($work) {
            $case = DB::table('property_cases')->where('id', $work->case_id)->lockForUpdate()->first();
            $item = DB::table('telephony_dispatches')->where('id', $work->id)->lockForUpdate()->first();
            if (! $case || ! $item || $item->status !== 'pending') {
                return null;
            }

            $allowed = $this->liveTool($item->kind) && ! in_array($case->status, [...CaseState::TERMINAL, 'paused', 'escalated'], true)
                && now()->lt(Carbon::parse($item->created_at)->addMinutes(10));
            $number = $allowed ? $this->number($case, $item->kind) : null;
            DB::table('telephony_dispatches')->where('id', $item->id)->update([
                'status' => $number ? 'sending' : 'blocked', 'started_at' => now(), 'updated_at' => now(),
            ]);

            return $number ? [$number, $case->tenant_id] : null;
        }, 3);
        if (! $destination) {
            return;
        }

        [$to, $tenant] = $destination;
        $account = (string) config('agentcore.telephony.twilio_account');
        $from = (string) config('agentcore.telephony.twilio_from');
        $token = (string) config('agentcore.telephony.twilio_token');
        $call = $work->kind === 'initiatePhoneCall';
        $resource = $call ? 'Calls' : 'Messages';
        $payload = [
            'To' => $to,
            'From' => $from,
        ] + ($call
            ? ['Twiml' => '<Response><Say>Property support has an update for your maintenance request. Please contact your property team.</Say><Hangup/></Response>', 'Timeout' => 20, 'TimeLimit' => 30]
            : ['Body' => 'Property support has an update for your maintenance request. Please contact your property team.']);

        $callback = rtrim((string) config('agentcore.telephony.public_url'), '/');
        if ($call && str_starts_with($callback, 'https://')) {
            $payload['StatusCallback'] = $callback.'/webhooks/twilio/status';
            $payload['StatusCallbackMethod'] = 'POST';
        }
        try {
            $response = Http::asForm()->acceptJson()->withBasicAuth($account, $token)->withoutRedirecting()
                ->connectTimeout(3)->timeout(12)->post("https://api.twilio.com/2010-04-01/Accounts/$account/$resource.json", $payload);
            $reference = $response->successful() ? $response->json('sid') : null;
            $status = match (true) {
                is_string($reference) && preg_match('/^(CA|SM)[0-9a-fA-F]{32}$/D', $reference) === 1 => 'accepted',
                in_array($response->status(), [400, 401, 403, 404, 429], true) => 'rejected',
                default => 'uncertain',
            };
        } catch (ConnectionException) {
            $status = 'uncertain';
            $reference = null;
        }

        DB::transaction(function () use ($work, $call, $tenant, $reference, $status) {
            $updated = DB::table('telephony_dispatches')->where('id', $work->id)->where('status', 'sending')->update([
                'status' => $status, 'provider_reference' => $status === 'accepted' ? $reference : null, 'updated_at' => now(),
            ]);
            if ($updated === 1 && $status === 'accepted') {
                DB::table('communications')->insert([
                    'id' => $work->id, 'case_id' => $work->case_id, 'kind' => $work->kind, 'recipient' => 'customer',
                    'status' => 'accepted', 'created_at' => now(),
                ]);
                if ($call) {
                    DB::table('call_sessions')->insertOrIgnore([
                        'id' => Str::uuid()->toString(), 'tenant_id' => $tenant, 'case_id' => $work->case_id,
                        'provider' => 'twilio', 'reference' => $reference, 'status' => 'accepted', 'route' => 'customer',
                        'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }, 3);
    }

    private function number(object $case, string $tool): ?string
    {
        if (config('agentcore.telephony.tenant') !== $case->tenant_id
            || ! preg_match('/^AC[a-fA-F0-9]{32}$/D', (string) config('agentcore.telephony.twilio_account'))
            || ! preg_match('/^\+[1-9][0-9]{6,14}$/D', (string) config('agentcore.telephony.twilio_from'))
            || (string) config('agentcore.telephony.twilio_token') === '') {
            return null;
        }

        $data = DB::table('directory')->where('tenant_id', $case->tenant_id)->where('kind', 'customer')->where('id', $case->customer_id)->value('details');
        $profile = is_string($data) ? json_decode($data, true) : [];
        $channel = $tool === 'sendSMS' ? 'sms' : 'voice';
        if (($profile['consent'][$channel] ?? null) !== true || ! is_string($profile['phone_ciphertext'] ?? null)) {
            return null;
        }

        try {
            $number = Crypt::decryptString($profile['phone_ciphertext']);
        } catch (DecryptException) {
            return null;
        }

        return preg_match('/^\+[1-9][0-9]{6,14}$/D', $number) && in_array($number, config('agentcore.telephony.allowlist'), true) ? $number : null;
    }
}
