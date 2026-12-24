# REST API

Base: `/api/v1`. Create a token in Settings and send `Authorization: Bearer <token>`. The token is limited to one workspace and your role there. 240 requests a minute.

| Method and path | Purpose |
|---|---|
| GET, POST `/workflows` | list (`q`, `status`, `category`, `tag`), create |
| GET, PUT, DELETE `/workflows/{id}` | read, update, delete |
| POST `/workflows/validate` | `{definition}` → `{valid, errors}` |
| POST `/workflows/{id}/status` | `{status: draft\|active\|archived}` |
| POST `/workflows/{id}/run` | `{input}`; optional `Idempotency-Key` header |
| POST `/workflows/{id}/duplicate`, `/workflows/import` | clone, import |
| GET `/workflows/{id}/export`, `/versions` | export, history |
| POST `/workflows/{id}/versions/{n}` | restore a version |
| POST `/workflows/{id}/webhook` | new webhook URL and secret |
| GET `/workflows/{id}/webhook-logs` | recent calls |
| GET `/executions`, `/executions/{id}` | history and details |
| POST `/executions/{id}/cancel\|rerun\|resume` | control a run |
| GET `/templates`; POST `/templates/{key}` | gallery, create from one |
| GET, POST `/credentials`; PUT, DELETE `/credentials/{id}` | secrets are write-only |
| GET, POST `/records`; DELETE `/records/{id}` | data store |
| GET, PUT `/workspace`; POST `/workspaces`, `/switch`, `/members`; DELETE `/members/{id}` | workspaces |
| GET `/nodes`, `/dashboard`, `/audit` | node catalogue, metrics, audit |

```bash
curl -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"input":{"name":"Asha"}}' http://localhost:8000/api/v1/workflows/1/run
```

## Webhooks

`/hooks/{token}`, only while the workflow is active. The secret depends on the chosen authentication:

| Setting | Send |
|---|---|
| token | `X-Webhook-Token: <secret>` |
| basic | user `openflow`, password `<secret>` |
| hmac | `X-Signature: sha256=<HMAC-SHA256 of the raw body>` |

`Idempotency-Key` stops the same delivery running twice. The answer is `202 {execution, status}`, or the output of a Webhook response node. 60 calls a minute per webhook.
