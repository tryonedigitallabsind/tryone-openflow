# TRYONE OpenFlow

**Connect. Automate. Simplify.**

Free, self-hosted visual workflow automation by [Tryone Digital Labs](https://www.tryonedigitallabsind.com/). Build a workflow on a canvas, start it by hand, by webhook, on a schedule or from an event, and see exactly what every step did. It needs no paid API.

![Workflow editor](docs/screenshots/editor.png)

## What it does

- **Editor:** add, connect, configure, duplicate and delete nodes; validate; activate; clone; version history; import and export JSON.
- **Triggers:** manual, incoming webhook, cron schedule with time zone, every N minutes, application event, new data store record.
- **Actions:** HTTP GET/POST/PUT/PATCH/DELETE, SMTP email, webhook response, data store, local files, events.
- **Logic and data:** IF/ELSE, switch, filter, map, delay, variables, JSON parse and transform, CSV read and write, text and date formatting.
- **Runs:** queued, with per-step input and output, retries, error branches, cancel, run again and retry from the failed step.
- **Workspaces:** Admin, Member and Read-only roles; encrypted credentials; audit log; REST API with tokens.
- **Templates:** 12 ready starting points.

## Quick start with Docker

```bash
git clone https://github.com/tryonedigitallabsind/tryone-openflow.git
cd tryone-openflow
printf 'APP_KEY=base64:%s\nDB_PASSWORD=%s\n' "$(openssl rand -base64 32)" "$(openssl rand -hex 16)" > .env
docker compose up -d --build
```

Open http://localhost:8000 and create the first account. Compose starts the web app, a queue worker, the scheduler and MySQL.

## Without Docker

See [docs/INSTALL.md](docs/INSTALL.md).

## Documentation

[Install](docs/INSTALL.md) · [Deployment](docs/DEPLOYMENT.md) · [Architecture and database](docs/ARCHITECTURE.md) · [API](docs/API.md) · [Custom nodes](docs/CUSTOM_NODES.md) · [Security](SECURITY.md)

## Limits you should know

- There are no ready-made connectors for particular services (Slack, Sheets and so on). Use their HTTP APIs with the HTTP nodes.
- Branches run one after another, not in parallel. A node runs when at least one incoming connection is active. There is no loop node.
- Outbound HTTP connects directly; corporate HTTP proxies are not supported.
- Email has been built on SMTP but not tested against a real mail provider.
- No independent security audit has been done.

## Tests

```bash
php artisan test          # backend
npm test && npm run build # interface
cd e2e && npm ci && npx playwright install chromium && npx playwright test
```

MIT licence.
