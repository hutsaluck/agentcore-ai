<?php

namespace Tests\Feature;

use App\Agent\Application\ToolExecutor;
use App\Agent\Domain\Decision;
use App\Agent\Infrastructure\CaseRepository;
use App\Models\User;
use App\Telephony\TwilioDelivery;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class TwilioDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_live_sms_needs_human_approval_consent_and_durable_delivery_claim(): void
    {
        config([
            'agentcore.demo_password' => 'synthetic-local-password',
            'agentcore.telephony.mode' => 'twilio',
            'agentcore.telephony.tenant' => DatabaseSeeder::TENANT,
            'agentcore.telephony.allow_outbound' => true,
            'agentcore.telephony.allowlist' => ['+12025550124'],
            'agentcore.telephony.twilio_from' => '+12025550123',
            'agentcore.telephony.twilio_account' => 'AC'.str_repeat('e', 32),
            'agentcore.telephony.twilio_token' => str_repeat('a', 32),
        ]);
        $this->seed();
        $this->actingAs(User::query()->where('email', 'operator@agentcore.test')->firstOrFail());
        $case = DB::table('property_cases')->where('tenant_id', DatabaseSeeder::TENANT)->sole();
        DB::table('property_cases')->where('id', $case->id)->update(['active_agent' => 'customer']);
        DB::table('directory')->where('id', DatabaseSeeder::CUSTOMER)->update([
            'details' => CaseRepository::json(['consent' => ['sms' => true], 'phone_ciphertext' => Crypt::encryptString('+12025550124')]),
        ]);
        $url = 'https://api.twilio.com/2010-04-01/Accounts/'.config('agentcore.telephony.twilio_account').'/Messages.json';
        Http::preventStrayRequests();
        Http::fake([$url => Http::response(['sid' => 'SM'.str_repeat('b', 32)], 201)]);
        $cases = app(CaseRepository::class);
        $result = DB::transaction(function () use ($case, $cases) {
            $current = $cases->scoped(DatabaseSeeder::TENANT, $case->id, true);
            $result = app(ToolExecutor::class)->execute($current, new Decision('sendSMS', (object) []), Str::uuid()->toString());
            $cases->advance($current, 'agent.decision', $result->state, $result->fields, $result->data, null);

            return $result;
        });
        $this->assertSame('approval_required', $result->outcome);
        $this->assertDatabaseCount('telephony_dispatches', 0);
        Http::assertNothingSent();

        $id = $result->data['approval_id'];
        $this->postJson("/api/v1/cases/$case->id/approvals/$id", ['action' => 'approve'])->assertAccepted();
        Http::assertNothingSent();
        $gateway = app(TwilioDelivery::class);
        $gateway->deliver($id);
        $gateway->deliver($id);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->url() === $url && $request['To'] === '+12025550124');
        $this->assertDatabaseHas('telephony_dispatches', ['id' => $id, 'status' => 'accepted']);
        $this->assertDatabaseCount('communications', 1);
    }
}
