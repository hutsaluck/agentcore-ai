# Deployment and recovery

```mermaid
flowchart TD
    Client --> Edge[TLS edge in staging / production]
    Edge --> N[Nginx]
    N --> App[PHP-FPM replicas]
    N --> WS[Reverb]
    App --> DB[(PostgreSQL)]
    App --> Redis[(Redis)]
    Supervisor --> Horizon
    Supervisor --> Scheduler
    Horizon --> DB
    Horizon --> Redis
    Scheduler --> DB
    Prometheus --> N
    Grafana --> Prometheus
```

## Local and CI

`./ops/bootstrap-local.sh` generates local secrets and builds the Compose stack. A single migration service runs before application and workers start. Supervisor runs Horizon and the scheduler. Nginx exposes port 8080 on host loopback. PostgreSQL, Redis, and the Reverb backend stay on the Compose network. For a different local port, set `PORT` and match `APP_URL`.

```sh
docker compose --profile observability up -d
docker compose exec -T app php artisan migrate:status
docker compose exec -T app php artisan horizon:status
docker compose stop
```

Grafana is forwarded to host port 3001. Change or provision credentials if enabling the observability profile. Prometheus scrapes a private Nginx listener. The default environment has neither a Sentry DSN nor a trace collector destination.

## Staging and production

Use a controlled registry and immutable artifact digests. Inject secrets per environment and use `APP_ENV=production`, `APP_DEBUG=false`, a TLS `APP_URL`, `SESSION_SECURE_COOKIE=true`, and a restrictive Reverb origin list. Omit `DEMO_PASSWORD` outside local and testing. Provision the first tenant/user through deployment administration and enable the appropriate provider and tenant controls only once service-level budgets and consent procedures are approved.

Take a PostgreSQL backup or verified snapshot before migration. Restrict migration to one replica, verify `/ready`, the first Horizon consumption, Reverb subscriptions, and failure rates after deploying. Roll back by restoring the previous image and workload configuration after checking migration compatibility. For incompatible schema changes, recover from a validated snapshot or apply a reviewed forward change. Do not remove local Compose volumes as part of rollback.

Reverb horizontal deployments require its Redis scaling option and origin/upgrade settings. PostgreSQL should have managed backups, restore drills, storage encryption, and private authenticated connections. Review Redis authentication, network ACLs, provider egress, secrets, TLS termination, quotas, and costs before production enablement.

Set `AGENT_OTEL_URL=http://otel:4318/v1/traces` to enable trace export to the local collector profile, then restart the PHP and worker services. Worker spans link back to the initiating HTTP trace through the durable work record. The exporter carries bounded request/case/work identifiers and role metadata. Optional Sentry publishes only normalized application failure classes and release metadata.

Nginx uses Docker's internal DNS resolver with a five-second cache for PHP-FPM and Reverb. A web container can keep routing after upstream containers are recreated.
