# PHP Agent Runtime

`AgentRuntime::tick` processes a durable work ID. The version recorded in that work row identifies the state on which a decision may act. A stopped or older version is discarded before sending context to the model where possible. The model call runs outside the database transaction.

```mermaid
flowchart TD
    E[Case event] --> O[Transactional work record]
    O --> H[Horizon job]
    H --> C{Claim version and reserve budget}
    C -->|Current| M[Model selects one available function]
    C -->|Limit reached| X[Escalate]
    M -->|Provider failure| B[Bounded retry with jitter]
    M --> V[Lock case and recheck version and lease]
    V -->|Stale| A[Record discarded decision]
    V -->|Current| T[Validate tool and business policy]
    T --> K[Checkpoint result and update case]
    K -->|Continue| O
    K -->|Approval or participant event needed| P[Park case]
    K -->|Completion verified| Z[Close case]
```

Work claims expire after 60 seconds. The Horizon job has a 50-second timeout and Redis visibility is 90 seconds. The scheduler looks for available work every five seconds. Expired leases are eligible for redelivery with a fresh claim token. Three failed attempts or 24 consecutive steps without a new event escalate the case. After a parameterless inspection returns a result, the next decision receives that result and a tool list without the just-completed inspection. A repeat detector limits identical recent decisions. Pause and stop invalidate in-flight versions; resume starts a new bounded sequence.

Provider adapters normalize native function calls to a single tool name and JSON object. OpenAI Responses uses strict function schemas. Gemini, Anthropic and Ollama expose equivalent native calls with their own payload shapes, followed by the same Opis validator locally. Model refusals, unavailable providers and malformed decisions do not execute a tool. Remote providers require an explicit enable flag and published upper-bound cost rates configured by the operator. A fallback name authorizes routing a matching projection to that provider. Context and provider-side limits are configuration boundaries. Reservations conservatively count when delivery or billing is uncertain. Per-provider traffic gates and circuit time windows use the configured cache.

The inspector records tools, outcomes, short deterministic reasons, retry attempts, tool results, usage, provider and latency. It does not request hidden reasoning. OpenAI optionally accepts streamed Responses via `OPENAI_STREAM_DECISIONS=true`. Only the final completed event can authorize evaluation of a tool call. Other adapters use complete turn requests. The realtime channel publishes case updates independently of model streaming.

- [Laravel queues](https://laravel.com/docs/13.x/queues)
- [OpenAI function calling](https://developers.openai.com/api/docs/guides/function-calling)
- [Anthropic tools](https://platform.claude.com/docs/en/agents-and-tools/tool-use/define-tools)
- [Gemini function calling](https://ai.google.dev/gemini-api/docs/function-calling)
- [Ollama tool calling](https://docs.ollama.com/capabilities/tool-calling)

For local Ollama models that are less reliable with native tools, `OLLAMA_STRUCTURED_DECISIONS=true` constrains the selected name to the offered function list and passes the parsed choice through the same schema and policy checks. See [Ollama structured outputs](https://docs.ollama.com/capabilities/structured-outputs).
