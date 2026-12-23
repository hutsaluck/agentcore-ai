# ADR-004 — Acknowledge unknown telephony outcomes

Status: Proposed.

## Context

A paid phone request can succeed remotely before the local process receives an acknowledgment. Request replay can call the same person twice.

## Decision

An approved Twilio delivery advances from pending to sending before the first provider request. Each case and communication kind has one allowed outbound attempt as a conservative policy. Recovery reclaims pending work. After a network failure or expired sending window, the outcome becomes uncertain and needs operator reconciliation.

## Consequences

Provider charges and customer contact are bounded. A process failure before the network call can leave an unsent message in need of manual resolution. A case can continue independently of a provider acknowledgement, which the UI shows separately.

## Alternatives

Automatic resend improves eventual delivery at the risk of repeat contact or charges. Provider-specific idempotency can change this decision if demonstrated for the particular API call.

## References

[Twilio Call resource](https://www.twilio.com/docs/voice/api/call-resource)
