# Performance

The web layer accepts asynchronous commands. Horizon workers isolate model requests from user HTTP requests. Indexed tenant queries and cursor pagination bound case list work. Directory and history reads have explicit output limits. PostgreSQL claims serialize each case while independent cases can proceed concurrently. Provider requests have connect and total deadline limits. Redis throttles requests and transports queue signals, and PostgreSQL holds durable recovery state.

```sh
node frontend-tests/load.mjs
```

The script issues 100 local readiness requests with concurrency 8 and reports failures and p50/p95. The final local Compose run returned 100 successful responses, p50 36.78 ms and p95 51.17 ms. An earlier check returned p50 28.05 ms and p95 38.39 ms. The endpoint checks PostgreSQL and Redis. It does not measure paid model latency, user workflow throughput, or production saturation. Run after warmup under controlled resource settings for comparisons, reporting CPU, memory, queue depth and case distribution.

To diagnose pressure, compare worker backlog with eligible outbox depth, provider rate-limit errors, and PostgreSQL wait statistics. Increase worker count only after measuring per-tenant load and external provider capacity. Reduce context size or feature data if model latency dominates.
