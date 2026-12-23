# Evaluations

[evaluations/cases.json](../evaluations/cases.json) defines expected case status, ordered required tool subsequences, and allowed policy denials. After producing a case in a synthetic run, evaluate the recorded evidence:

```sh
docker compose exec -T app php artisan agent:evaluate <case-uuid> awaiting-contractor
```

The command scores status and expected tool matches, and reports applied steps, denied actions or loops, escalation, elapsed model time, token usage and estimated cost. Exit status communicates pass or fail. Run the same dataset for each configured model with matching starting state and opportunities to take actions. Keep deterministic regression checks distinct from measured model performance.

For batches, aggregate per-case pass rate, explicit required-tool recall, applied steps divided by recorded steps, closed cases divided by eligible completed scenarios, recoveries divided by injected failures, escalations, and cost per eligible case. A blocked improper action is counted separately from an applied incorrect action established by domain review. The supplied fixture validates observable outcomes and avoids hidden reasoning as a metric.

## Local real-model smoke

Start the optional service, pull a tool-capable public model, and run the bounded single-decision probe. The default workspace continues to use the mock.

```sh
docker compose -f compose.yaml -f ops/ollama.compose.yaml --profile local-model up -d ollama
docker compose -f compose.yaml -f ops/ollama.compose.yaml exec -T ollama ollama pull qwen3:1.7b
docker compose -f compose.yaml -f ops/ollama.compose.yaml exec -T \
  -e OLLAMA_URL=http://ollama:11434 -e OLLAMA_MODEL=qwen3:1.7b \
  app php artisan agent:probe-local
```

Real-case evaluations use a separate PostgreSQL database with synthetic records. A successful probe establishes tool selection on its small candidate set. Broader scenarios exercise native arguments, delegation, policies and recovery.
