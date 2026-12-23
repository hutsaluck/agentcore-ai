# Delegation

The Supervisor delegates a bounded objective using `delegateTask(agent, objective)`. Only one specialist holds a mutable case at a time. A specialist returns `done`, `blocked`, or `needs_input` via `returnTask`. The case stores the objective, active role and specialist outcome. Participant events can restart the supervisor with the latest evidence.

```mermaid
sequenceDiagram
    participant Event as Participant event
    participant Supervisor
    participant Specialist
    participant Case as Shared case state
    Event->>Case: Verified operator event
    Case->>Supervisor: New version
    Supervisor->>Specialist: Objective and scoped tools
    Specialist->>Case: Record tool outcomes
    Specialist->>Supervisor: Return delegated outcome
    Supervisor->>Case: Continue or wait for evidence
```

| Role | Responsibility |
| --- | --- |
| Supervisor | Classification, delegation, escalation, verified closure |
| Customer | Customer updates and sandbox CRM activity |
| Contractor | Eligible contractor search, rate estimate, request for acceptance |
| Scheduling | Apply matching slot evidence and request commitment approval |
| Telephony | Sandbox calls and transfers, configured Twilio delivery requests |
| Quality | Cross-check contractor completion and customer confirmation |

Independent cases can run on separate workers. The case version and appointment uniqueness protect shared writes. Within-case parallel delegation would need independent claims, merge rules and additional concurrency tests.
