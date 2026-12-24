# Custom nodes

A node is PHP code installed by whoever runs the server. It is **not** sandboxed: only add code you trust. Workflow users can never upload code.

1. Write a class that implements `App\Engine\NodeProvider`. See `examples/ReverseTextNode.php`.
2. Add it to `providers` in `config/openflow.php`.
3. Restart the queue worker.

Rules:

- Read settings with `$context->string('name')` or `$context->get('name')` so placeholders work.
- Return `new NodeResult($output, ports: ['main'])`.
- Throw `NodeException($message, retryable: false)` for errors that retrying cannot fix.
- Make outbound HTTP calls only through `App\Support\SafeHttp`.
- Get secrets with `$context->credential()`, which hides them in stored logs.

Field types: `text`, `textarea`, `number`, `select`, `checkbox`, `keyvalue`, `conditions`, `credential`.
