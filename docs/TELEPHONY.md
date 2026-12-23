# Telephony

The default sandbox has no provider credentials. An operator links a mock inbound session to a tenant case, sees it in the session table, and can simulate operator handoff. Case Playground supplies participant events independently of telephony. No raw phone number is sent to the browser or model.

```mermaid
flowchart LR
    A[Inbound provider callback] --> S{Configured provider and valid signature}
    S -->|Rejected| N[No case or session changes]
    S -->|Verified| D[Deduplicate by provider call reference]
    D --> R{Configured operator destination}
    R -->|Available| H[Provider routes to operator]
    R -->|Absent| U[Fixed unavailable message]
    M[Sandbox call] --> C[Link to tenant case]
    C --> T[Simulated operator handoff]
```

Twilio voice webhooks validate the documented signature against the configured HTTPS URL and original form parameters. Vonage answer webhooks accept POST JSON and verify HS256 via a standard JWT library, provider issuer, API key, application ID, issued-at window and body digest. Provider callbacks record minimal session metadata and use configured operator routing. Caller ID is not sufficient to authorize case disclosure.

Optional Twilio outbound sending requires the tenant-specific mode, explicit outbound enablement, approved tool action, directory phone ciphertext, per-channel consent, destination allowlist, and configured credentials. The worker sends only fixed message content. A pending dispatch can be blocked by a later pause or cancellation. Once a request starts, unknown network outcomes become `uncertain`. Reconcile the provider before any manual action. The worker never automatically replays paid requests. Provider acknowledgement is recorded separately from confirmed delivery.

ConversationRelay, Media Streams, live SIP, transcription, recording, Vonage outbound, and end-to-end PSTN verification remain follow-up work. Outbound Twilio, secure callback contracts, and sandbox handoff are exercised with synthetic inputs and HTTP fakes.

- [Twilio webhook security](https://www.twilio.com/docs/usage/security)
- [Twilio Call resource](https://www.twilio.com/docs/voice/api/call-resource)
- [Vonage signed webhooks](https://developer.vonage.com/en/getting-started/concepts/webhooks)

Twilio inbound calls can use a signed DTMF menu before the configured operator route. Signed outbound status callbacks update terminal call state when they correspond to a known submitted call.
