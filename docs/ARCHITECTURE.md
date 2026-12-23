# Architecture

AgentCore uses a Laravel modular monolith with a dedicated PHP agent cycle. Domain classes own case invariants and normalized decisions. Application services coordinate policy, delegation and work. Infrastructure adapts Laravel persistence and network providers. Controllers authenticate operators and expose projections to React.

## System context

```mermaid
flowchart LR
    O[Property operator] --> W[AgentCore workspace]
    P[Customer and contractor] --> O
    T[Twilio or Vonage] --> W
    W --> M[Configured model provider]
    W --> T
    W --> A[Human approver]
```

## Containers

```mermaid
flowchart LR
    B[Browser] --> N[Nginx]
    N --> F[Laravel PHP-FPM]
    N --> R[Reverb]
    F --> D[(PostgreSQL)]
    F --> C[(Redis)]
    S[Scheduler] --> D
    S --> C
    C --> H[Horizon workers]
    H --> D
    H --> R
    H --> L[Model or phone provider]
    P[Prometheus] --> N
    G[Grafana] --> P
```

## Components

```mermaid
flowchart TB
    UI[Inertia / REST controllers] --> Case[CaseActions]
    V[Signed telephony gateways] --> Store[(Database)]
    W[ProcessAgentWork] --> R[AgentRuntime]
    R --> M[MemoryStore]
    R --> G[LLMProvider]
    R --> A[AgentOrchestrator]
    R --> E[ToolExecutor]
    E --> T[ToolRegistry / policy]
    E --> H[Approval / dispatch]
    Case --> Repo[CaseStateRepository]
    R --> Repo
    Repo --> Store
```

PostgreSQL is authoritative. Horizon dispatches each work ID and PostgreSQL verifies ownership and version before committing. Redis or WebSocket delivery loss cannot invalidate case history. The UI refreshes private projections after Reverb events and polls as a fallback.

A model provider receives a bounded projection and tool declarations for the active role. Tools provide structured results, including reasons for deterministic denial. The specialized profiles share case evidence and have per-agent working notes. Cases can run concurrently. Within one case, a single version and one active role serialize competing mutations.

For rationale and trade-offs, see [durable checkpoints](adr/001-durable-agent.md), [model and tool boundaries](adr/002-model-and-tools.md), and [telephony](adr/003-telephony.md).

The domain state rules and normalized model decisions are framework-independent. Application coordination deliberately uses Laravel's transaction and queue infrastructure. The tool catalogue and some policy checks share PostgreSQL persistence code, which keeps the initial monolith compact and would need an explicit application port before extracting those modules as independent services.
