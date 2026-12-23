# Security

Review basis [OWASP ASVS 5.0](https://asvs.owasp.org/) and the [OWASP GenAI Top 10](https://genai.owasp.org/llm-top-10/). The application implements selected controls with tests. A production assessment also requires the target environment, approved provider contracts, and review of infrastructure and perimeter configuration.

| Control | Implementation and evidence |
| --- | --- |
| Authentication and CSRF | Laravel session login, regenerated sessions, route CSRF, registered webhook exclusions, login throttling |
| Authorization | Tenant binding on every requester case or call query, tenant membership gate, separate operator/approver/admin roles |
| Tool boundaries | Registered native calls, JSON Schema, business checks again at approval, no model-provided network destinations or administrative capabilities |
| Webhooks | Signed and provider-bound Twilio/Vonage inputs, call reference deduplication, timestamp validation for Vonage |
| Audit | Case event sequence, structured checkpoints, consent-gated delivered actions, membership event trail, request ID |
| Privacy | Encrypted messages, bounded retention, explicit model text sharing, fixed-tool templates, browser redaction by projection |
| Reliability | Transactional state and outbox, per-version checks, one-time approval, durable unknown-delivery state |
| Browser | Escaped React render, SameSite session cookie, local Nginx security response headers |
| Supply chain | Composer and npm lockfiles and advisory checks in CI |

Production requires HTTPS and a secure session cookie. Restrict provider egress, keep DB, Redis and workers on private networks, and provision storage-level encryption for volume and backup data. Within PostgreSQL, case metadata and audit rows are queryable. Encrypt directory phone values using Laravel Crypt. Configure backup recovery before rotating application encryption keys. Keep Sentry free of user payload and authorize destinations before sending telemetry.

Report suspected issues privately to the service owner with request ID and environment. Avoid live provider credentials or tenant data in reproduction artifacts.
