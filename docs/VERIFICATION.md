# Local verification

Verified on 23 December 2026 in the project sandbox with Laravel 13, PHP 8.5, PostgreSQL 17, Redis 7.4, Nginx, Horizon and Reverb.

| Check | Evidence |
| --- | --- |
| Runtime and case fixtures | PHPUnit passed 22 tests and 160 assertions on both SQLite and PostgreSQL. Checks exercised contractor decline and replanning, confirm and reschedule, two-party completion, signed callback validation, tenant separation, no duplicate sandbox or paid-request delivery, approval gating, budgets, safety escalation and lease recovery. |
| Browser workflows | Both Playwright scenarios passed after the application container was recreated and Nginx resolved the upstream again. They checked desktop and mobile rendering, light/dark themes, keyboard command navigation, authenticated and private WebSocket subscription, duplicate case reuse, sandbox call creation and transfer. |
| Model providers | HTTP contracts cover native OpenAI, Anthropic, Gemini and Ollama tool calls and the completed OpenAI stream event. The local Qwen3 1.7B single-action probe selected `waitForEvent`. In a broader case it selected `delegateTask` with invalid parameters, which the runtime rejected. In an earlier schema-constrained run, Qwen3 1.7B repeated `updateCase` and the runtime escalated. With the final rules and schema-constrained Qwen3 4B, the model selected `getCaseState` and `updateCase` over five recorded decisions. The priority updates were unchanged and the repeat limit escalated the case. Neither local model completed the repair fixture. |
| Concurrency | Four concurrent PHP processes on dedicated PostgreSQL produced exactly one contractor contact and all four required steps in the evaluation sequence. An isolated Horizon worker resumed after a container restart and reached the waiting state with one contact record. |
| Observability | Prometheus could scrape the private metric listener and the local OpenTelemetry collector accepted a synthetic span. |
| Security | Scoped defensive review and harmless negative tests covered the session, tenant, approval, model, webhook and dial boundaries. Composer and npm reported zero known advisories in the audited lockfiles. |
| Performance | 100 readiness requests at concurrency 8, zero errors. p50 36.78 ms and p95 51.17 ms on the final Compose run. |
| Code quality | PHP syntax, PHPStan/Larastan, Laravel Pint, TypeScript and the production frontend build passed. Both Vitest tests passed. |

## Completion boundary

The required acceptance scope is partially fulfilled. The local operational workspace, PHP Runtime, durable case state, multi-agent handoffs, approval flow, evaluation fixtures, signed telephony adapters and sandbox operation are present. The complete repair fixture passes with deterministic mock decisions. Live Twilio/Vonage accounts, remote model credentials, and production deployment were outside local verification.

Remaining product work includes real-time voice media with STT/TTS, SIP, consented transcripts and recordings, live CRM and calendar adapters, semantic retrieval, parallel delegation within a single case, and qualification of real LLMs across the complete repair dataset. Billing currently reports modeled token usage and estimated cost. Stronger production identity controls, TLS, storage encryption, restore drills, load qualification and independent security assessment are part of staging readiness.

The design reference image URLs were inaccessible. The interface uses an original operations-dashboard layout. The starting workspace had no Git repository, so the local review inspected the generated sources, configuration, and executed checks directly.
