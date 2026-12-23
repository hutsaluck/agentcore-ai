<?php

namespace Tests\Feature;

use Database\Seeders\DatabaseSeeder;
use Firebase\JWT\JWT;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Twilio\Security\RequestValidator;

final class TelephonyContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('tenants')->insert(['id' => DatabaseSeeder::TENANT, 'name' => 'Test tenant']);
        config(['agentcore.telephony.tenant' => DatabaseSeeder::TENANT, 'agentcore.telephony.operator' => '+12025550123']);
    }

    public function test_twilio_provider_signature_and_idempotent_recording(): void
    {
        $token = str_repeat('f', 32);
        $account = 'AC'.str_repeat('b', 32);
        $path = '/webhooks/twilio/voice';
        $base = 'https://voice.example.test';
        $payload = ['AccountSid' => $account, 'CallSid' => 'CA'.str_repeat('c', 32), 'From' => '+12025550124'];
        config([
            'agentcore.telephony.mode' => 'twilio', 'agentcore.telephony.twilio_token' => $token,
            'agentcore.telephony.twilio_account' => $account, 'agentcore.telephony.public_url' => $base,
        ]);
        $this->post($path, $payload)->assertForbidden();
        $this->assertDatabaseCount('call_sessions', 0);
        $signature = (new RequestValidator($token))->computeSignature($base.$path, $payload);
        $headers = ['X-Twilio-Signature' => $signature, 'Content-Type' => 'application/x-www-form-urlencoded'];
        $this->post($path, $payload, $headers)->assertOk()->assertSee('<Gather', false);
        $this->post($path, $payload, $headers)->assertOk();
        $choice = $payload + ['Digits' => '1'];
        $route = '/webhooks/twilio/route';
        $routeSignature = (new RequestValidator($token))->computeSignature($base.$route, $choice);
        $this->post($route, $choice, ['X-Twilio-Signature' => $routeSignature, 'Content-Type' => 'application/x-www-form-urlencoded'])
            ->assertOk()->assertSee('<Dial', false);
        $this->assertDatabaseCount('call_sessions', 1);
        $this->assertDatabaseHas('call_sessions', ['provider' => 'twilio', 'route' => 'operator']);
    }

    public function test_vonage_validates_signed_payload_and_application(): void
    {
        $secret = str_repeat('s', 64);
        $reference = '7f3ac6ac-caf1-4ed4-8f9c-96ac29415f8d';
        $application = 'b2091d78-027e-4f2a-82f1-a5cca0930788';
        $path = '/webhooks/vonage/answer';
        $payload = json_encode(['uuid' => $reference], JSON_THROW_ON_ERROR);
        config([
            'agentcore.telephony.mode' => 'vonage', 'agentcore.telephony.vonage_signature_secret' => $secret,
            'agentcore.telephony.vonage_application' => $application, 'agentcore.telephony.vonage_key' => 'synthetic',
        ]);
        $jwt = JWT::encode([
            'iss' => 'Vonage', 'api_key' => 'synthetic', 'application_id' => $application,
            'iat' => time(), 'payload_hash' => hash('sha256', $payload),
        ], $secret, 'HS256');
        $server = ['HTTP_AUTHORIZATION' => 'Bearer '.$jwt, 'CONTENT_TYPE' => 'application/json'];
        $this->call('POST', $path, server: $server, content: $payload.' ')->assertForbidden();
        $this->assertDatabaseCount('call_sessions', 0);
        $this->call('POST', $path, server: $server, content: $payload)->assertOk()->assertJsonPath('0.action', 'connect');
        $this->assertDatabaseCount('call_sessions', 1);
    }
}
