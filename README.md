# AgentCore AI

[![AgentCore checks](https://github.com/hutsaluck/agentcore-ai/actions/workflows/ci.yml/badge.svg?branch=master)](https://github.com/hutsaluck/agentcore-ai/actions/workflows/ci.yml)

A property-maintenance workspace built around a custom **PHP agent runtime**. Start with a tenant's heating outage, find a contractor, approve a visit, and close the case once the contractor and customer confirm the repair. Each decision, approval, and result stays with the case, so work can resume when a participant responds or a worker restarts.

**Stack** — PHP 8.4+, Laravel 13, PostgreSQL, Redis, Horizon, Reverb, React, TypeScript, and Inertia.

## Screenshots

The operations dashboard in the sandbox. Select either image to open it at full size.

<table>
  <tr>
    <th scope="col">Desktop</th>
    <th scope="col">Mobile</th>
  </tr>
  <tr>
    <td valign="top"><a href="docs/screenshots/dashboard-desktop.png"><img src="docs/screenshots/dashboard-desktop.png" width="575" alt="Desktop dashboard with workspace navigation, case metrics, agent workloads, and recent maintenance cases"></a></td>
    <td valign="top"><a href="docs/screenshots/dashboard-mobile.png"><img src="docs/screenshots/dashboard-mobile.png" width="185" alt="Mobile dashboard with compact navigation, stacked case metrics, and a case activity chart"></a></td>
  </tr>
</table>

## Run the sandbox

You need Git, Docker with Compose v2, and a host PHP CLI. Docker runs the application and builds the frontend. The host PHP CLI generates the local configuration.

```sh
git clone https://github.com/hutsaluck/agentcore-ai.git
cd agentcore-ai
./ops/bootstrap-local.sh
```

The first run builds the images, generates `.env`, runs the database migrations, and seeds a synthetic heating case. It uses a deterministic model and simulated phone calls, so the demo runs without provider credentials.

Open [localhost:8080](http://localhost:8080) and sign in as `operator@agentcore.test` with the `DEMO_PASSWORD` from your generated `.env`.

```sh
curl -fsS http://localhost:8080/ready  # Check readiness
docker compose stop                  # Stop services and keep local case data
```

## Walk through a repair

The sandbox demo follows a heating outage from case creation and simulated contractor contact to an operator-approved visit.

[![AgentCore AI demo showing a heating case, the agent contacting a contractor, and the operator approving the visit](docs/screenshots/repair-visit.gif)](docs/screenshots/repair-visit.gif)

1. Open **Cases → Heating outage at The Alden**. In **Execution inspector**, follow the agent until it contacts a contractor and waits for a reply.
2. In **AI playground**, record **Contractor reply → Declined**. Wait for the agent to choose and contact a replacement.
3. Record a **Customer detail** event with a future appointment time. Then record **Contractor reply → Accepted** with the same time.
4. Approve the appointment in **Approvals**. To try rescheduling, record a **Customer reschedule**, accept the new time as the contractor, and approve the replacement appointment.
5. Record **Work report → Completed** and **Customer confirmation → Confirmed**. The quality agent verifies both events before the supervisor closes the case.

To try the phone workflow, open **Telephony**, simulate an inbound call for a case, and transfer it to the sandbox operator. Use **Ctrl+K** or **Cmd+K** to jump between workspace pages.

## How the runtime works

```mermaid
flowchart LR
    Event["Operator or participant event"] --> DB["PostgreSQL case and outbox"]
    DB --> Queue["Redis queue and Horizon worker"]
    Queue --> Runtime["PHP agent runtime"]
    Runtime --> Choice["Model selects a tool"]
    Choice --> Policy{"Policy and approval"}
    Policy -->|Allowed| Result["Tool result and checkpoint"]
    Policy -->|Approval needed| Review["Human approval"]
    Review -->|Approved| Result
    Result --> DB
    DB --> UI["Workspace updates via Reverb"]
```

- **Durable execution.** PostgreSQL commits state changes and the outbox together. The worker checks its lease and the case version before applying a model decision. A restarted worker can pick up outstanding work, and a stale decision cannot overwrite a newer event.
- **Specialist handoffs.** The supervisor delegates work to customer, contractor, scheduling, telephony, or quality agents. Each agent gets case context and a scoped set of tools.
- **Controlled side effects.** Tools enforce tenant scope, validate arguments, and require human approval for commitments such as scheduling. The inspector shows what the agent tried and the result of each decision.

Start with the [runtime](docs/AGENT-RUNTIME.md) or [architecture decisions](docs/adr) for the implementation details.

## What has been verified

| Area | Evidence |
| --- | --- |
| Repair workflow | The sandbox covers contractor refusal, reassignment, human approval, rescheduling, and closure after both parties confirm. |
| Persistence and recovery | 22 PHPUnit tests and 160 assertions passed on SQLite and PostgreSQL. A local Horizon worker resumed an in-progress case after restart and recorded one contractor contact. |
| Browser and CI | Playwright covers the desktop and mobile workspace, private WebSocket subscription, and sandbox call transfer. GitHub Actions runs the build, tests, dependency checks, and browser scenarios. |
| Model and telephony adapters | Contract tests cover OpenAI, Anthropic, Gemini, Ollama, and signed Twilio and Vonage callbacks. Local Qwen3 trials selected tools, and the runtime escalated repeated decisions before the case was closed. |

The sandbox completes the repair with its deterministic provider. Full repair completion with a live model, real voice media and SIP, and live CRM and calendar integrations remain open. [Verification report](docs/VERIFICATION.md)

## Explore the repository

| I want to… | Read |
| --- | --- |
| Understand the system | [Architecture](docs/ARCHITECTURE.md) · [Case state](docs/CASE-STATE.md) · [Tool calling](docs/TOOL-CALLING.md) |
| Use the API or configure phone integrations | [API guide](docs/API.md) · [OpenAPI spec](docs/openapi.json) · [Telephony](docs/TELEPHONY.md) |
| Run tests or qualify a model | [Testing](docs/TESTING.md) · [Evaluations](docs/EVALUATIONS.md) · [Performance](docs/PERFORMANCE.md) |
| Review operational controls | [Security](docs/SECURITY.md) · [Threat model](docs/THREAT-MODEL.md) · [Deployment](docs/DEPLOYMENT.md) |

## License

[MIT](LICENSE)
