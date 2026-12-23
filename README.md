# AgentCore AI

Stateful property-maintenance operations built on a PHP Agent Runtime. The application uses Laravel 13, PostgreSQL, Redis, Horizon, Reverb, and a React + Inertia operations workspace. The local environment starts in sandbox mode with a deterministic model fixture and synthetic directory entries.

## Start locally

Docker Desktop or Docker Engine with Compose v2, and PHP for generating the local configuration.

```sh
./ops/bootstrap-local.sh
docker compose ps -a
curl -fsS http://localhost:8080/ready
```

Open [AgentCore AI](http://localhost:8080) and sign in as `operator@agentcore.test` using `DEMO_PASSWORD` from the locally generated `.env`. Keep that password in the local workspace. The first startup creates a heating case using synthetic records. An existing open case with the same property and issue is reused.

## Try a repair

1. Open the heating case and follow the worker in Execution Inspector. Wait until a contractor has been contacted.
2. In AI Playground, record a contractor decline and wait for the replacement assignment.
3. Record a Customer detail with a future time, then a Contractor reply accepting that same time.
4. Open Approvals and approve the appointment. To move it, record a Customer reschedule and a new Contractor reply, then approve the replacement appointment.
5. Record a Work report as completed and a Customer confirmation as confirmed. The quality agent verifies both before the supervisor closes the case.
6. To test the call path, open Telephony, simulate an inbound call linked to a case, and transfer it to the sandbox operator.

The workspace contains Overview, Cases, Agent control, Execution inspector, Telephony, Approvals, AI playground, and tenant member administration. Workspace searches are available with Ctrl/Cmd+K.

## Documentation

| Topic | Details |
| --- | --- |
| Architecture | [Architecture](docs/ARCHITECTURE.md), [implementation phases](docs/IMPLEMENTATION.md), [ADRs](docs/adr) |
| Runtime | [PHP runtime](docs/AGENT-RUNTIME.md), [delegation](docs/AGENT-ORCHESTRATION.md), [tools](docs/TOOL-CALLING.md), [cases and memory](docs/CASE-STATE.md) |
| Interfaces | [API guide](docs/API.md), [OpenAPI 3.1](docs/openapi.json), [telephony](docs/TELEPHONY.md) |
| Verification | [Testing](docs/TESTING.md), [evaluations](docs/EVALUATIONS.md), [performance](docs/PERFORMANCE.md) |
| Operations | [Security](docs/SECURITY.md), [threat model](docs/THREAT-MODEL.md), [deployment](docs/DEPLOYMENT.md) |

[Local verification and remaining scope](docs/VERIFICATION.md).
