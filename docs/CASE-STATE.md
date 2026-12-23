# Case state and memory

A case persists independently of any particular message or call. The database holds a current state row, versioned event journal, periodic snapshots, encrypted message history, approvals, separate communication records, and model checkpoints. Customer and property belong to the same tenant and the property has an explicit customer relation. A nullable unique open-case key prevents duplicate work for the same property and issue.

```mermaid
stateDiagram-v2
    [*] --> New
    New --> Running
    Running --> Waiting
    Waiting --> Running: participant event
    Running --> Approval
    Approval --> Running: authorized decision
    Approval --> Escalated: expired or policy failure
    Running --> Escalated: safety or exhausted limit
    Escalated --> Running: operator resumes
    Running --> Paused
    Paused --> Running
    Running --> Closed: verified completion
    Paused --> Cancelled: operator stops
    Closed --> [*]
    Cancelled --> [*]
```

```mermaid
erDiagram
    TENANTS ||--o{ USERS : owns
    TENANTS ||--o{ DIRECTORY : owns
    TENANTS ||--o{ PROPERTY_CASES : owns
    PROPERTY_CASES ||--o{ CASE_EVENTS : journals
    PROPERTY_CASES ||--o{ CASE_SNAPSHOTS : snapshots
    PROPERTY_CASES ||--o{ CASE_MESSAGES : has
    PROPERTY_CASES ||--o{ AGENT_WORK : queues
    AGENT_WORK ||--o| AGENT_CHECKPOINTS : produces
    PROPERTY_CASES ||--o{ APPROVALS : requests
    APPROVALS ||--o| TELEPHONY_DISPATCHES : authorizes
    PROPERTY_CASES ||--o| APPOINTMENTS : books
    PROPERTY_CASES ||--o{ CALL_SESSIONS : references
```

Each accepted change appends an event in the same transaction as the projection update. A stable participant key with matching content is replay-safe. An existing key with different content returns 409. Snapshot inspection via `agent:replay <case UUID>` returns status and journal positions without rerunning effects.

Working notes are scoped to the assigned agent. Structured participant signals are case memory and the current case projection supplies long-lived business facts. The maintenance knowledge checklist is versioned in the repository. Context bounds include the last four results, four short working notes, up to four optional conversation excerpts and a final payload limit. Raw messages are encrypted and expire on a scheduled retention job. Models receive free text only if `AGENT_SHARE_MESSAGES` is enabled. PostgreSQL pgvector and semantic retrieval are outside the current delivery.
