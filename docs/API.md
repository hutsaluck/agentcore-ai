# API

[OpenAPI 3.1 specification](openapi.json) describes the session-authenticated REST endpoints. Mutations require the Laravel session cookie and CSRF token. The tenant is taken from server-side membership. UUIDs supplied by clients are always scoped to the authenticated organization. Use `Accept: application/json` for diagnostics.

- `201` creates a case or member. Reusing an open case returns `200` and `created: false`.
- `202` acknowledges an accepted event, state command, decision, or sandbox call. Agent work runs in the background.
- `403` indicates an authenticated role cannot perform the action. Tenant-scoped mismatches return `404` where a resource is addressed.
- `409` covers incompatible state or stale approvals. Reload a case before another control action.
- `422` identifies invalid input. `429` indicates throttling.
- Case lists use bounded cursor pagination. The sort is creation time plus the case UUID as a tie-breaker.
- The private Reverb channel carries case ID and version. Clients refetch authorized projections after a message.

Example participant payload on `POST /api/v1/cases/{caseId}/events`:

```json
{
  "kind": "customer_detail",
  "key": "6c62511b-4c66-4388-b34b-792ba1eb3675",
  "starts_at": "2027-02-01T10:00:00+00:00",
  "message": "I can be onsite for this time."
}
```

Contractor replies and work reports require the assigned contractor UUID. The event API is an authenticated operator intake interface. Self-service participant identity and public callback authorization are separate integration contracts.
