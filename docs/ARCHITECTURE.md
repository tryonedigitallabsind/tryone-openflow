# Architecture

```
React + React Flow (resources/js)
        │ session + CSRF  /app-api          API token  /api/v1          public  /hooks/{token}
        ▼
Controllers ─ Workspace middleware (identity, role, workspace)
        ▼
Dispatcher (trigger → execution record) ─▶ database queue ─▶ RunExecution ─▶ Engine
Scheduler (openflow:tick) ──────────────┘                                     │
                                                      NodeRegistry ◀──────────┘
                                                      SafeHttp (all outbound HTTP)
```

## Execution

Each run keeps a copy of the definition, so editing a workflow never changes a run in progress. Status: `pending → running → success | failed | cancelled`, with `waiting` for delays and timed retries. A worker claims a run with one conditional update, so a job delivered twice does nothing the second time. If a worker dies mid-run the run is marked failed after 15 minutes; it is not replayed automatically, because actions such as emails may already have happened.

## Workflow JSON

```json
{"version":1,
 "nodes":[{"id":"t","type":"trigger.manual","name":"","config":{},"onError":"stop","retries":0,"retryDelay":0,"position":{"x":0,"y":0}}],
 "edges":[{"from":"t","port":"main","to":"next"}]}
```

## Database

| Table | Holds |
|---|---|
| users, workspaces, workspace_members | accounts and roles |
| api_tokens | SHA-256 of each token |
| workflows, workflow_versions | definition, status, webhook token, encrypted secret, next run time |
| credentials | encrypted values |
| executions | definition copy, status, input, encrypted resume state, idempotency key |
| node_executions | per step input, output, error, attempt |
| records | built-in data store |
| webhook_logs, audit_logs | request and action history |

Schema: `database/migrations`.
