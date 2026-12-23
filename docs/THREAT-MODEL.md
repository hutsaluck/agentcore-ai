# Threat model

Assets include tenant identities and cases, case evidence and appointment commitments, provider keys, protected telephone destinations, usage budgets, signed callbacks, and the audit trail.

| Trust boundary | Failure | Implemented control | Residual risk |
| --- | --- | --- | --- |
| Browser → session → tenant query | Cross-tenant access, stolen session, forged write | Membership guard, scoped queries, session regeneration, CSRF and throttling | Production identity federation, MFA and external assessment remain |
| Participant / retrieved text → context → model | Instruction-like text changes model output | Default exclusion of free text, model-independent tools, schemas, execution policies | Models can still choose suboptimal permitted read and reversible actions |
| Case → approval → scheduling | Stale approval or slot overlap | Exact case version, expiry, role gate, PostgreSQL lock and unique slot | Calendar integration and time-range capacity rules require a dedicated adapter |
| Redis delivery → worker → DB | Duplicate work, stale result or stop during request | Leased outbox, compare-and-set case version, atomic checkpoint | Model HTTP spend may repeat after an uncertain request |
| Webhook → gateway → call session | Forged provider data or repeated delivery | SDK-backed check, canonical URL, JWT claims and digest, provider reference dedupe | Telephone routing and carrier configuration require external verification |
| Approval → Twilio request | Repeated charge, wrong recipient, or data disclosure | Tenant, destination allowlist, channel consent, fixed content, capped delivery, uncertainty state | In-flight provider effects require reconciliation |
| Database → metrics/export | Query or message leakage through diagnostics | Encrypted messages, metadata-only metrics/traces, production debug off | Restrict collector access and review custom outputs in the deployed environment |

Direct participants, webhooks and LLMs are untrusted actors for authorization. Safety flags stop automatic execution and route to a human. Keyword recognition is a conservative supplement to the explicit safety event and has limited language coverage.
