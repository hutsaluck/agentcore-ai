<?php

namespace App\Http\Controllers;

use App\Agent\Infrastructure\CaseRepository;
use App\Telephony\InboundGateway;
use App\Telephony\TwilioGateway;
use App\Telephony\VonageGateway;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class TelephonyController extends Controller
{
    public function simulate(Request $request, CaseRepository $cases): JsonResponse
    {
        Gate::authorize('operate-cases');
        abort_unless(config('agentcore.telephony.mode') === 'mock', 404);
        $input = $request->validate(['case_id' => 'required|uuid', 'key' => 'required|uuid']);
        $case = $cases->scoped($request->user()->tenant_id, $input['case_id']);
        $reference = hash('sha256', $case->tenant_id.':'.$case->id.':'.$input['key']);
        $id = $this->record($case->tenant_id, 'mock', $reference, 'active', 'case', $case->id);

        return response()->json(['id' => $id, 'case_id' => $case->id], 202);
    }

    public function handoff(Request $request, string $callId): JsonResponse
    {
        Gate::authorize('operate-cases');
        abort_unless(config('agentcore.telephony.mode') === 'mock', 404);
        $query = DB::table('call_sessions')->where('tenant_id', $request->user()->tenant_id)->where('provider', 'mock')->where('id', $callId);
        abort_unless((clone $query)->exists(), 404);
        abort_unless((clone $query)->where('status', 'active')->update(['status' => 'transferred', 'route' => 'operator', 'updated_at' => now()]) === 1, 409);

        return response()->json(['status' => 'transferred']);
    }

    public function twilio(Request $request, TwilioGateway $gateway): Response
    {
        return $this->inbound($request, $gateway, 'twilio');
    }

    public function vonage(Request $request, VonageGateway $gateway): Response
    {
        return $this->inbound($request, $gateway, 'vonage');
    }

    public function twilioRoute(Request $request, TwilioGateway $gateway): Response
    {
        abort_unless(config('agentcore.telephony.mode') === 'twilio', 404);
        $reference = $gateway->reference($request, '/webhooks/twilio/route');
        $call = DB::table('call_sessions')->where('tenant_id', config('agentcore.telephony.tenant'))
            ->where('provider', 'twilio')->where('reference', $reference)->where('status', 'received')->first();
        abort_unless($call, 404);
        $operator = $request->request->get('Digits') === '1' ? $this->operator() : null;
        if ($operator) {
            DB::table('call_sessions')->where('id', $call->id)->update(['route' => 'operator', 'updated_at' => now()]);
        }

        return $gateway->connect($operator);
    }

    public function twilioStatus(Request $request, TwilioGateway $gateway): Response
    {
        abort_unless(config('agentcore.telephony.mode') === 'twilio', 404);
        $reference = $gateway->reference($request, '/webhooks/twilio/status');
        $status = (string) $request->request->get('CallStatus');
        if (in_array($status, ['completed', 'failed', 'busy', 'no-answer', 'canceled'], true)) {
            DB::table('call_sessions')->where('tenant_id', config('agentcore.telephony.tenant'))
                ->where('provider', 'twilio')->where('reference', $reference)->where('status', 'accepted')
                ->update(['status' => $status, 'updated_at' => now()]);
        }

        return response()->noContent();
    }

    private function operator(): ?string
    {
        $operator = (string) config('agentcore.telephony.operator');

        return preg_match('/^\+[1-9][0-9]{6,14}$/D', $operator) ? $operator : null;
    }

    private function inbound(Request $request, InboundGateway $gateway, string $provider): Response
    {
        abort_unless(config('agentcore.telephony.mode') === $provider, 404);
        $reference = $gateway->reference($request);
        $tenant = (string) config('agentcore.telephony.tenant');
        abort_unless(Str::isUuid($tenant) && DB::table('tenants')->where('id', $tenant)->exists(), 503);
        $operator = $this->operator();
        $route = $operator ? ($provider === 'twilio' ? 'ivr' : 'operator') : 'unavailable';
        $this->record($tenant, $provider, $reference, 'received', $route);

        return $gateway->answer($operator);
    }

    private function record(string $tenant, string $provider, string $reference, string $status, string $route, ?string $case = null): string
    {
        DB::table('call_sessions')->insertOrIgnore([
            'id' => Str::uuid()->toString(), 'tenant_id' => $tenant, 'case_id' => $case,
            'provider' => $provider, 'reference' => $reference, 'status' => $status,
            'route' => $route, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $id = DB::table('call_sessions')->where('tenant_id', $tenant)->where('provider', $provider)->where('reference', $reference)->value('id');
        abort_unless(is_string($id), 409);

        return $id;
    }
}
