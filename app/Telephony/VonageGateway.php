<?php

namespace App\Telephony;

use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class VonageGateway implements InboundGateway
{
    public function reference(Request $request): string
    {
        $secret = (string) config('agentcore.telephony.vonage_signature_secret');
        $key = (string) config('agentcore.telephony.vonage_key');
        $application = (string) config('agentcore.telephony.vonage_application');
        abort_unless(strlen($secret) >= 32 && $key !== '' && $application !== '' && $request->isJson(), 403);
        try {
            $claims = JWT::decode((string) $request->bearerToken(), new Key($secret, 'HS256'));
        } catch (\UnexpectedValueException|\DomainException|\InvalidArgumentException) {
            abort(403);
        }
        abort_unless(($claims->iss ?? '') === 'Vonage' && ($claims->api_key ?? '') === $key
            && ($claims->application_id ?? '') === $application && is_int($claims->iat ?? null)
            && abs(time() - $claims->iat) <= 300 && is_string($claims->payload_hash ?? null)
            && hash_equals(hash('sha256', $request->getContent()), $claims->payload_hash), 403);
        $reference = $request->json('uuid');
        abort_unless(is_string($reference) && Str::isUuid($reference), 422);

        return $reference;
    }

    public function answer(?string $operator): Response
    {
        return response()->json($operator
            ? [['action' => 'connect', 'timeout' => 20, 'endpoint' => [['type' => 'phone', 'number' => ltrim($operator, '+')]]]]
            : [['action' => 'talk', 'text' => 'Property support is unavailable.']]);
    }
}
