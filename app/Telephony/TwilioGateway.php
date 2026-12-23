<?php

namespace App\Telephony;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Twilio\Security\RequestValidator;
use Twilio\TwiML\VoiceResponse;

final class TwilioGateway implements InboundGateway
{
    public function reference(Request $request, string $endpoint = '/webhooks/twilio/voice'): string
    {
        $token = (string) config('agentcore.telephony.twilio_token');
        $account = (string) config('agentcore.telephony.twilio_account');
        $base = rtrim((string) config('agentcore.telephony.public_url'), '/');
        $parameters = $request->request->all();
        abort_unless($token !== '' && $account !== '' && str_starts_with($base, 'https://')
            && $request->isMethod('POST') && $request->getQueryString() === null
            && ($parameters['AccountSid'] ?? null) === $account, 403);
        foreach ($parameters as $value) {
            abort_unless(is_string($value), 400);
        }
        $signature = (string) $request->header('X-Twilio-Signature');
        abort_unless((new RequestValidator($token))->validate($signature, $base.$endpoint, $parameters), 403);
        $reference = $parameters['CallSid'] ?? '';
        abort_unless(preg_match('/^CA[a-fA-F0-9]{32}$/D', $reference), 422);

        return $reference;
    }

    public function answer(?string $operator): Response
    {
        if (! $operator) {
            return $this->connect(null);
        }

        $response = new VoiceResponse;
        $gather = $response->gather(['input' => 'dtmf', 'numDigits' => 1, 'timeout' => 5,
            'action' => rtrim((string) config('agentcore.telephony.public_url'), '/').'/webhooks/twilio/route',
            'method' => 'POST']);
        $gather->say('For property support, press one.');
        $response->say('No selection was received.');
        $response->hangup();

        return response((string) $response, 200, ['Content-Type' => 'application/xml']);
    }

    public function connect(?string $operator): Response
    {
        $response = new VoiceResponse;
        if ($operator) {
            $response->say('We are connecting you to property support.');
            $response->dial($operator, ['timeout' => 20, 'timeLimit' => 60]);
        }
        $response->say('Property support is unavailable.');
        $response->hangup();

        return response((string) $response, 200, ['Content-Type' => 'application/xml']);
    }
}
